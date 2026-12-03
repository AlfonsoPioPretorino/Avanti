<?php

declare(strict_types=1);

use App\Actions\Onboarding\CreateShop;
use App\Enums\ShopRole;
use App\Enums\ShopStatus;
use App\Livewire\Onboarding\NewShop;
use App\Livewire\Shop\Onboarding\Wizard;
use App\Models\Category;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();

    $this->shop = Shop::factory()->create(['address_line' => null, 'postal_code' => null, 'city' => null, 'province' => null, 'phone' => null]);
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->owner = $this->ownerMember->user;
});

function onboardingWizard(Shop $shop, User $user, int $step): Testable
{
    return Livewire::withQueryParams(['passo' => $step])->actingAs($user)->test(Wizard::class, ['shop' => $shop]);
}

it('saves the basics through UpdateShopProfile without touching the address', function () {
    $this->shop->forceFill(['address_line' => 'Via Roma 1', 'city' => 'Milano'])->save();
    $category = Category::factory()->create();

    onboardingWizard($this->shop, $this->owner, 1)
        ->set('name', ' Nuovo nome ')
        ->set('category_id', (string) $category->id)
        ->set('description', 'Descrizione')
        ->set('address_line', 'NON SALVARE')
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 2);

    expect($this->shop->fresh())
        ->name->toBe('Nuovo nome')
        ->category_id->toBe($category->id)
        ->description->toBe('Descrizione')
        ->address_line->toBe('Via Roma 1');
});

it('requires a complete address and normalises contacts', function () {
    onboardingWizard($this->shop, $this->owner, 2)
        ->call('next')
        ->assertHasErrors(['address_line', 'postal_code', 'city', 'province'])
        ->assertSet('step', 2)
        ->set('address_line', 'Via Roma 1')
        ->set('postal_code', '20100')
        ->set('city', 'Milano')
        ->set('province', 'mi')
        ->set('phone', '02 1234 5678')
        ->set('website', 'www.esempio.it')
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 3);

    expect($this->shop->fresh())
        ->province->toBe('MI')
        ->phone->toBe('+390212345678')
        ->website->toBe('https://www.esempio.it');
});

it('pre-fills suggested hours and saves them through SaveOpeningHours', function () {
    $component = onboardingWizard($this->shop, $this->owner, 3);

    expect($component->get('days')[1])->toBe([['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:00']])
        ->and($component->get('days')[7])->toBe([]);
    expect($this->shop->openingHours()->count())->toBe(0);

    $component->call('next')->assertHasNoErrors()->assertSet('step', 4);

    expect($this->shop->openingHours()->count())->toBe(11);
});

it('rejects an empty or invalid week', function () {
    $component = onboardingWizard($this->shop, $this->owner, 3)->set('days', []);
    $component->call('next')->assertHasErrors('days')->assertSet('step', 3);

    $component->set('days', [1 => [['start' => '13:00', 'end' => '09:00']]])
        ->call('next')->assertHasErrors('days.1.0.end');

    expect($this->shop->openingHours()->count())->toBe(0);
});

it('adds services assigned to the owner and requires at least one', function () {
    $component = onboardingWizard($this->shop, $this->owner, 4)
        ->call('next')
        ->assertHasErrors('serviceName')
        ->assertSet('step', 4)
        ->set('serviceName', 'Taglio uomo')
        ->set('serviceDuration', 30)
        ->set('servicePrice', '18,50')
        ->call('addService')
        ->assertHasNoErrors()
        ->assertSet('serviceName', '')
        ->assertSee('Taglio uomo');

    $service = $this->shop->services()->sole();

    expect($service)
        ->price_cents->toBe(1850)
        ->duration_minutes->toBe(30)
        ->is_active->toBeTrue()
        ->and($service->staff()->pluck('shop_members.id')->all())->toBe([$this->ownerMember->id]);

    $component->set('serviceName', '')->set('serviceDuration', 7)->set('servicePrice', 'abc')
        ->call('addService')
        ->assertHasErrors(['serviceName', 'serviceDuration', 'servicePrice']);

    $component->call('removeService', $service->id);
    expect($service->fresh()->trashed())->toBeTrue();
});

it('invites staff or adds staff without login, and can be skipped', function () {
    onboardingWizard($this->shop, $this->owner, 5)
        ->set('staffName', 'Luca')
        ->set('staffEmail', 'luca@example.com')
        ->call('addStaff')
        ->assertHasNoErrors()
        ->set('staffMode', 'without_login')
        ->set('staffName', 'Postazione 2')
        ->call('addStaff')
        ->assertHasNoErrors()
        ->set('staffMode', 'invite')
        ->set('staffName', '')
        ->set('staffEmail', 'non-una-email')
        ->call('addStaff')
        ->assertHasErrors(['staffName', 'staffEmail'])
        ->call('skip')
        ->assertSet('step', 6);

    Notification::assertSentOnDemand(StaffInvitation::class);
    expect($this->shop->members()->where('display_name', 'Luca')->value('invited_email'))->toBe('luca@example.com')
        ->and($this->shop->members()->where('display_name', 'Postazione 2')->whereNull('user_id')->where('is_active', true)->exists())->toBeTrue();
});

it('saves the booking rules through UpdateBookingSettings', function () {
    onboardingWizard($this->shop, $this->owner, 6)
        ->set('auto_confirm', false)
        ->set('cancellation_notice_hours', 48)
        ->set('min_lead_time_minutes', 120)
        ->set('slot_interval_minutes', 30)
        ->set('booking_horizon_days', 90)
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 7);

    $settings = $this->shop->fresh()->booking_settings;

    expect($settings->autoConfirm)->toBeFalse()
        ->and($settings->cancellationNoticeHours)->toBe(48)
        ->and($settings->minLeadTimeMinutes)->toBe(120)
        ->and($settings->slotIntervalMinutes)->toBe(30)
        ->and($settings->bookingHorizonDays)->toBe(90)
        ->and($settings->maxFutureBookingsPerCustomer)->toBe(3);

    onboardingWizard($this->shop, $this->owner, 6)
        ->set('slot_interval_minutes', 7)
        ->call('next')
        ->assertHasErrors('slot_interval_minutes')
        ->assertSet('step', 6);
});

it('uploads logo and cover and saves the accent colour', function () {
    $component = onboardingWizard($this->shop, $this->owner, 7)
        ->set('logo', UploadedFile::fake()->image('logo.png', 800, 800))
        ->assertHasNoErrors()
        ->set('cover', UploadedFile::fake()->image('cover.jpg', 2000, 900))
        ->assertHasNoErrors();

    $shop = $this->shop->fresh();
    Storage::disk('public')->assertExists($shop->logo_path);
    Storage::disk('public')->assertExists($shop->cover_path);

    $component->call('removeLogo');
    Storage::disk('public')->assertMissing($shop->logo_path);

    $component->set('accentColor', '2f6fde')->call('next')->assertHasNoErrors()->assertSet('step', 8);
    expect($this->shop->fresh()->accent_color)->toBe('#2F6FDE');

    onboardingWizard($this->shop, $this->owner, 7)->set('accentColor', 'rosso')->call('next')->assertHasErrors('accentColor');
});

it('lets branding be skipped and goes back without saving', function () {
    onboardingWizard($this->shop, $this->owner, 7)
        ->set('accentColor', '#000000')
        ->call('skip')
        ->assertSet('step', 8)
        ->call('back')
        ->assertSet('step', 7);

    expect($this->shop->fresh()->accent_color)->toBeNull();
});

it('walks the whole happy path from sign-up to publish', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();
    RateLimiter::clear(CreateShop::throttleKey($user));

    Livewire::actingAs($user)->test(NewShop::class)
        ->set('name', 'Studio Sorriso')
        ->set('category_id', (string) $category->id)
        ->call('save')
        ->assertHasNoErrors();

    $shop = Shop::query()->where('slug', 'studio-sorriso')->sole();

    onboardingWizard($shop, $user, 2)
        ->set('address_line', 'Via Dante 5')->set('postal_code', '10121')->set('city', 'Torino')->set('province', 'TO')
        ->call('next')->assertHasNoErrors()->assertSet('step', 3)
        ->call('next')->assertHasNoErrors()->assertSet('step', 4)
        ->set('serviceName', 'Visita')->set('serviceDuration', 45)->set('servicePrice', '')
        ->call('addService')->assertHasNoErrors()
        ->call('next')->assertSet('step', 5)
        ->call('skip')->assertSet('step', 6)
        ->call('next')->assertHasNoErrors()->assertSet('step', 7)
        ->call('skip')->assertSet('step', 8)
        ->call('publish')
        ->assertHasNoErrors()
        ->assertSet('justPublished', true)
        ->assertSee(__('onboarding.published.title'))
        ->assertSee(url('/s/studio-sorriso'))
        ->assertSee(route('shop.qr.index', ['shop' => $shop]));

    expect($shop->fresh())
        ->status->toBe(ShopStatus::Active)
        ->is_published->toBeTrue()
        ->and($shop->members()->sole()->role)->toBe(ShopRole::Owner)
        ->and(Service::query()->where('shop_id', $shop->id)->sole()->price_cents)->toBeNull();
});
