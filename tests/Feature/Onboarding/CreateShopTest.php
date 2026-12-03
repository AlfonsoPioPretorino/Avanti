<?php

declare(strict_types=1);

use App\Actions\Onboarding\CreateShop;
use App\Domain\Onboarding\ShopSlug;
use App\Enums\ShopRole;
use App\Enums\ShopStatus;
use App\Livewire\Onboarding\NewShop;
use App\Models\Category;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(['first_name' => 'Giulia', 'last_name' => 'Rossi']);
    $this->category = Category::factory()->create();
    RateLimiter::clear(CreateShop::throttleKey($this->user));
});

it('shows the create page to verified users only', function () {
    $this->get(route('shops.create'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('shops.create'))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($this->user)
        ->get('/gestione/nuovo')
        ->assertOk()
        ->assertSeeLivewire(NewShop::class)
        ->assertSee($this->category->name);
});

it('creates a draft shop with the creator as bookable owner and redirects to the wizard', function () {
    Livewire::actingAs($this->user)
        ->test(NewShop::class)
        ->set('name', 'Barberia Da Giulia')
        ->set('category_id', (string) $this->category->id)
        ->set('description', '  Tagli classici  ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('shop.onboarding', ['shop' => 'barberia-da-giulia', 'passo' => 2]));

    $shop = Shop::query()->where('slug', 'barberia-da-giulia')->firstOrFail();

    expect($shop)
        ->name->toBe('Barberia Da Giulia')
        ->description->toBe('Tagli classici')
        ->status->toBe(ShopStatus::Draft)
        ->is_published->toBeFalse()
        ->timezone->toBe('Europe/Rome')
        ->and($shop->booking_settings->autoConfirm)->toBeTrue();

    $owner = $shop->members()->sole();

    expect($owner)
        ->user_id->toBe($this->user->id)
        ->role->toBe(ShopRole::Owner)
        ->display_name->toBe('Giulia Rossi')
        ->is_bookable->toBeTrue()
        ->is_active->toBeTrue()
        ->calendar_color->toBe('#C2372E')
        ->and($this->user->fresh()->isOwnerOf($shop))->toBeTrue();
});

it('validates the input', function () {
    Livewire::actingAs($this->user)
        ->test(NewShop::class)
        ->set('name', '')
        ->set('category_id', '999999')
        ->call('save')
        ->assertHasErrors(['name', 'category_id']);

    expect(Shop::query()->count())->toBe(0);
});

it('generates unique slugs with numeric suffixes, including soft-deleted shops', function () {
    $action = app(CreateShop::class);
    $input = ['name' => 'Salone Bella', 'category_id' => $this->category->id];

    $first = $action->handle($this->user, $input);
    $second = $action->handle($this->user, $input);
    $second->delete();
    $third = $action->handle($this->user, $input);

    expect([$first->slug, $second->slug, $third->slug])->toBe(['salone-bella', 'salone-bella-2', 'salone-bella-3']);
});

it('never uses reserved words or empty slugs', function () {
    expect(ShopSlug::generate('Nuovo'))->toBe('nuovo-2')
        ->and(ShopSlug::generate('???'))->toBe('attivita')
        ->and(ShopSlug::generate('Caffè & Più'))->toBe('caffe-piu')
        ->and(strlen(ShopSlug::generate(str_repeat('abc ', 40))))->toBeLessThanOrEqual(ShopSlug::MAX_LENGTH);
});

it('limits shop creation to 5 per day per user', function () {
    $action = app(CreateShop::class);

    foreach (range(1, CreateShop::MAX_PER_DAY) as $i) {
        $action->handle($this->user, ['name' => "Negozio {$i}", 'category_id' => $this->category->id]);
    }

    expect(fn () => $action->handle($this->user, ['name' => 'Uno di troppo', 'category_id' => $this->category->id]))
        ->toThrow(ValidationException::class);

    expect(Shop::query()->count())->toBe(CreateShop::MAX_PER_DAY);

    // Another user is not affected.
    $other = User::factory()->create();
    RateLimiter::clear(CreateShop::throttleKey($other));
    expect($action->handle($other, ['name' => 'Altro', 'category_id' => $this->category->id]))->toBeInstanceOf(Shop::class);
});
