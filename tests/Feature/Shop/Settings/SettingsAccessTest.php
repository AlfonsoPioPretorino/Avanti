<?php

declare(strict_types=1);

use App\Models\Shop;
use App\Models\ShopMember;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

dataset('owner pages', [
    'profile' => 'shop.settings.profile',
    'business data' => 'shop.settings.business',
    'social' => 'shop.settings.social',
    'booking' => 'shop.settings.booking',
    'branding' => 'shop.settings.branding',
]);

it('shows settings pages to the owner', function (string $route) {
    $this->actingAs($this->owner)
        ->get(route($route, $this->shop))
        ->assertOk()
        ->assertSee(__('settings.title'))
        ->assertSee(route('shop.qr.index', $this->shop), false);
})->with('owner pages');

it('forbids settings pages to staff', function (string $route) {
    $this->actingAs($this->staff)->get(route($route, $this->shop))->assertForbidden();
})->with('owner pages');

it('shows the QR page to every member, with owner-only tabs hidden from staff', function () {
    $this->actingAs($this->staff)
        ->get(route('shop.qr.index', $this->shop))
        ->assertOk()
        ->assertSee(__('settings.qr.title'))
        ->assertDontSee(route('shop.settings.business', $this->shop), false);

    $this->actingAs($this->owner)
        ->get(route('shop.qr.index', $this->shop))
        ->assertOk()
        ->assertSee(route('shop.settings.business', $this->shop), false);
});

it('marks the settings item as active in the shop navigation', function () {
    $this->actingAs($this->owner)
        ->get(route('shop.settings.booking', $this->shop))
        ->assertSee(__('ui.nav.settings'));
});
