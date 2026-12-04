<?php

declare(strict_types=1);

use App\Enums\LocationSource;
use App\Jobs\GeocodeShop;
use App\Livewire\Shop\Settings\Profile;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
| Map pin in settings → profile: owner-only, validated, scoped to the shop in the URL.
*/

beforeEach(function () {
    $this->shop = Shop::factory()->active()->located(45.4642, 9.19)->create(['city' => 'Milano']);
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

it('shows where the pin comes from', function () {
    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->assertSee(__('maps.settings.title'))
        ->assertSee(__('maps.settings.status_geocoded'))
        ->assertSee('45.4642');

    $this->shop->forceFill(['latitude' => null, 'longitude' => null, 'location_source' => null])->saveQuietly();

    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop->fresh()])
        ->assertSee(__('maps.settings.status_pending'))
        ->assertSee(__('maps.settings.use_address'));
});

it('lets the owner place the pin by hand', function () {
    Queue::fake();

    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->call('saveLocation', 45.4517123, '9.1691456')
        ->assertDispatched('toast', type: 'success', message: __('maps.settings.saved'))
        ->assertSee(__('maps.settings.status_manual'));

    expect($this->shop->fresh())
        ->latitude->toBe('45.4517123')
        ->longitude->toBe('9.1691456')
        ->location_source->toBe(LocationSource::Manual);
    Queue::assertNothingPushed();
});

it('rejects an invalid pin', function (mixed $lat, mixed $lng) {
    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->call('saveLocation', $lat, $lng)
        ->assertDispatched('toast', type: 'error');

    expect($this->shop->fresh())->latitude->toBe('45.4642000')->location_source->toBe(LocationSource::Geocoded);
})->with([
    'latitude out of range' => [95, 9],
    'longitude out of range' => [45, 200],
    'not a number' => ['abc', 9],
    'missing' => [null, null],
]);

it('re-locates the shop from its address on request', function () {
    config(['geo.geocoder' => 'nominatim']);
    $this->shop->forceFill(['location_source' => LocationSource::Manual])->saveQuietly();
    Queue::fake();

    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->call('useAddressLocation')
        ->assertDispatched('toast', type: 'success');

    expect($this->shop->fresh())->latitude->toBeNull()->location_source->toBeNull();
    Queue::assertPushed(GeocodeShop::class, fn (GeocodeShop $job): bool => $job->shopId === $this->shop->id);
});

it('does not let staff move the pin', function (string $method, array $args) {
    Livewire::actingAs($this->staff)
        ->test(Profile::class, ['shop' => $this->shop])
        ->assertForbidden();

    // A former owner replaying the action: checked again on every call.
    $component = Livewire::actingAs($this->owner)->test(Profile::class, ['shop' => $this->shop]);
    $this->shop->members()->where('user_id', $this->owner->id)->update(['role' => 'staff']);

    $component->call($method, ...$args)->assertForbidden();

    expect($this->shop->fresh())->latitude->toBe('45.4642000')->location_source->toBe(LocationSource::Geocoded);
})->with([
    'place' => ['saveLocation', [41.9, 12.5]],
    'use address' => ['useAddressLocation', []],
]);

it('does not let an owner move another shop pin', function () {
    $other = Shop::factory()->active()->located(41.9028, 12.4964)->create();
    ShopMember::factory()->for($other)->owner()->create();

    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $other])
        ->assertForbidden();
});

it('does not let the client swap the shop of the component', function () {
    $other = Shop::factory()->active()->create();

    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->set('shop', $other->id);
})->throws(CannotUpdateLockedPropertyException::class);
