<?php

declare(strict_types=1);

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;

beforeEach(function () {
    $this->shop = Shop::factory()->create(['name' => 'Barberia Uno']);
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
});

it('shows the onboarding checklist to owners of unpublished shops', function () {
    $this->actingAs($this->owner)->get(route('shop.dashboard', ['shop' => $this->shop]))
        ->assertOk()
        ->assertSee(__('onboarding.checklist.title'))
        ->assertSee(__('onboarding.checklist.hours'))
        ->assertSee(route('shop.onboarding', ['shop' => $this->shop]), false)
        ->assertSee(__('onboarding.dashboard.draft'));
});

it('hides the checklist from staff', function () {
    $staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;

    $this->actingAs($staff)->get(route('shop.dashboard', ['shop' => $this->shop]))
        ->assertOk()
        ->assertDontSee(__('onboarding.checklist.title'));
});

it('shows a published badge and the public URL for published shops', function () {
    $this->shop->forceFill(['status' => ShopStatus::Active, 'is_published' => true])->save();

    $this->actingAs($this->owner)->get(route('shop.dashboard', ['shop' => $this->shop]))
        ->assertOk()
        ->assertDontSee(__('onboarding.checklist.title'))
        ->assertSee(__('onboarding.dashboard.published'))
        ->assertSee(url('/s/'.$this->shop->slug));
});

it('lists the user shops and the create link in the account menu', function () {
    $other = Shop::factory()->create(['name' => 'Negozio Altrui']);
    ShopMember::factory()->for($other)->owner()->create();

    $this->actingAs($this->owner)->get(route('account.profile'))
        ->assertOk()
        ->assertSee(__('onboarding.nav.manage_shops'))
        ->assertSee('Barberia Uno')
        ->assertSee(route('shop.dashboard', ['shop' => $this->shop]), false)
        ->assertDontSee('Negozio Altrui')
        ->assertSee(route('shops.create'), false);

    $this->actingAs(User::factory()->create())->get(route('account.profile'))
        ->assertOk()
        ->assertDontSee(__('onboarding.nav.manage_shops'))
        ->assertSee(__('onboarding.nav.create_shop'));
});

it('shows the business CTA on the home page (registration first for guests)', function () {
    $this->get('/')->assertOk()
        ->assertSee(__('onboarding.home.cta_title'))
        ->assertSee(route('register'), false);

    $this->actingAs($this->owner)->get('/')->assertOk()->assertSee(route('shops.create'), false);
});
