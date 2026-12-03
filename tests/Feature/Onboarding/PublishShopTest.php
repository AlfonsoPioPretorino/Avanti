<?php

declare(strict_types=1);

use App\Actions\Onboarding\PublishShop;
use App\Actions\Onboarding\UnpublishShop;
use App\Domain\Onboarding\OnboardingChecklist;
use App\Enums\ShopStatus;
use App\Livewire\Shop\Onboarding\Wizard;
use App\Models\OpeningHour;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Factory shops already have name, category and address: add hours and an active service. */
function publishableShop(Shop $shop): Shop
{
    OpeningHour::factory()->for($shop)->create(['day_of_week' => 1]);
    Service::factory()->for($shop)->create(['is_active' => true]);

    return $shop;
}

beforeEach(function () {
    $this->shop = Shop::factory()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->owner = $this->ownerMember->user;
});

it('derives the checklist from the shop data', function () {
    $this->shop->forceFill(['address_line' => null])->save();

    $checklist = OnboardingChecklist::for($this->shop);

    expect($checklist->items)->toBe([
        'basics' => true,
        'address' => false,
        'hours' => false,
        'services' => false,
        'staff' => true,
        'branding' => false,
    ])->and($checklist->missing())->toBe(['address', 'hours', 'services'])
        ->and($checklist->canPublish())->toBeFalse()
        ->and($checklist->completedCount())->toBe(2)
        ->and($checklist->totalCount())->toBe(6);

    $this->shop->forceFill(['address_line' => 'Via Roma 1', 'accent_color' => '#2F6FDE'])->save();
    publishableShop($this->shop);

    $checklist = OnboardingChecklist::for($this->shop->fresh());
    expect($checklist->missing())->toBe([])->and($checklist->canPublish())->toBeTrue()->and($checklist->isDone('branding'))->toBeTrue();
});

it('does not count inactive services or non-bookable/inactive members', function () {
    OpeningHour::factory()->for($this->shop)->create();
    Service::factory()->for($this->shop)->create(['is_active' => false]);
    $this->ownerMember->forceFill(['is_bookable' => false])->save();
    ShopMember::factory()->for($this->shop)->staff()->inactive()->create();

    expect(OnboardingChecklist::for($this->shop)->missing())->toBe(['services', 'staff']);
});

it('blocks publishing while required items are missing, listing them', function () {
    try {
        app(PublishShop::class)->handle($this->owner, $this->shop);
        $this->fail('Expected a validation exception.');
    } catch (ValidationException $e) {
        expect($e->errors()['publish'])->toBe([
            __('onboarding.publish.missing.hours'),
            __('onboarding.publish.missing.services'),
        ]);
    }

    expect($this->shop->fresh())->status->toBe(ShopStatus::Draft)->is_published->toBeFalse();
});

it('publishes a complete shop from the wizard and shows the success screen', function () {
    publishableShop($this->shop);

    Livewire::withQueryParams(['passo' => 8])->actingAs($this->owner)
        ->test(Wizard::class, ['shop' => $this->shop])
        ->call('publish')
        ->assertHasNoErrors()
        ->assertSee(__('onboarding.published.title'));

    expect($this->shop->fresh())->status->toBe(ShopStatus::Active)->is_published->toBeTrue();
});

it('shows missing items when publishing from the wizard too early', function () {
    Livewire::withQueryParams(['passo' => 8])->actingAs($this->owner)
        ->test(Wizard::class, ['shop' => $this->shop])
        ->call('publish')
        ->assertHasErrors('publish')
        ->assertSet('justPublished', false)
        ->assertSee(__('onboarding.publish.missing.hours'));
});

it('never publishes a suspended shop', function () {
    publishableShop($this->shop);
    $this->shop->forceFill(['status' => ShopStatus::Suspended])->save();

    expect(fn () => app(PublishShop::class)->handle($this->owner, $this->shop))
        ->toThrow(ValidationException::class, __('onboarding.publish.suspended'));

    expect($this->shop->fresh())->status->toBe(ShopStatus::Suspended)->is_published->toBeFalse();
});

it('re-checks suspension under lock even with a stale model', function () {
    publishableShop($this->shop);
    Shop::query()->whereKey($this->shop->id)->update(['status' => ShopStatus::Suspended->value]);

    expect(fn () => app(PublishShop::class)->handle($this->owner, $this->shop))->toThrow(ValidationException::class);
    expect($this->shop->fresh()->is_published)->toBeFalse();
});

it('lets only owners publish or unpublish', function () {
    publishableShop($this->shop);
    $staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;

    expect(fn () => app(PublishShop::class)->handle($staff, $this->shop))->toThrow(AuthorizationException::class);

    $this->shop->forceFill(['status' => ShopStatus::Active, 'is_published' => true])->save();
    expect(fn () => app(UnpublishShop::class)->handle($staff, $this->shop))->toThrow(AuthorizationException::class);
    expect($this->shop->fresh()->is_published)->toBeTrue();
});

it('unpublishes without changing the status', function () {
    $this->shop->forceFill(['status' => ShopStatus::Active, 'is_published' => true])->save();

    Livewire::withQueryParams(['passo' => 8])->actingAs($this->owner)
        ->test(Wizard::class, ['shop' => $this->shop])
        ->assertSee(__('onboarding.publish.unpublish'))
        ->call('unpublish')
        ->assertHasNoErrors();

    expect($this->shop->fresh())->status->toBe(ShopStatus::Active)->is_published->toBeFalse();
});
