<?php

declare(strict_types=1);

use App\Domain\Account\AccountArea;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/*
 * Switching between the customer side and the shop management (AccountArea): where login lands, the
 * "Area clienti" switch, the remembered side, and the account menu of the shop area.
 */

function login(mixed $test, User $user): TestResponse
{
    return $test->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
}

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create(['name' => 'Barberia Uno']);
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
});

it('lands an owner of one shop on its dashboard and a customer on the home page', function () {
    login($this, $this->owner)->assertRedirect(route('shop.dashboard', $this->shop));

    auth()->logout();
    login($this, User::factory()->create())->assertRedirect(route('home'));
});

it('lands on the side used last on this device', function () {
    $this->withCookie(AccountArea::COOKIE, AccountArea::CUSTOMER);
    login($this, $this->owner)->assertRedirect(route('home'));

    $second = Shop::factory()->active()->create(['name' => 'Barberia Due']);
    ShopMember::factory()->for($second)->owner()->for($this->owner)->create();

    auth()->logout();
    $this->withCookie(AccountArea::COOKIE, $second->slug);
    login($this, $this->owner)->assertRedirect(route('shop.dashboard', $second));
});

it('ignores a remembered shop the user no longer manages, and sends owners of several shops home', function () {
    $other = Shop::factory()->active()->create();
    ShopMember::factory()->for($other)->owner()->create();

    $this->withCookie(AccountArea::COOKIE, $other->slug);
    login($this, $this->owner)->assertRedirect(route('shop.dashboard', $this->shop));

    auth()->logout();
    $second = Shop::factory()->active()->create();
    ShopMember::factory()->for($second)->owner()->for($this->owner)->create();
    $this->withCookie(AccountArea::COOKIE, '');
    login($this, $this->owner)->assertRedirect(route('home'));
});

it('lets the page the user was going to win (e.g. a booking in progress)', function () {
    $this->withSession(['url.intended' => url('/prenota/qualcosa')]);

    login($this, $this->owner)->assertRedirect(url('/prenota/qualcosa'));
});

it('remembers the shop on page views of its management and the customer side after "Area clienti"', function () {
    $this->actingAs($this->owner)->get(route('shop.dashboard', $this->shop))
        ->assertOk()
        ->assertCookie(AccountArea::COOKIE, $this->shop->slug);

    $this->actingAs($this->owner)->get(route('account.switch-to-customer'))
        ->assertRedirect(route('home'))
        ->assertCookie(AccountArea::COOKIE, AccountArea::CUSTOMER);

    auth()->logout();
    $this->get(route('account.switch-to-customer'))->assertRedirect(route('login'));
});

it('shows the account menu in the shop area with the customer side and every shop of the user', function () {
    $second = Shop::factory()->active()->create(['name' => 'Barberia Due']);
    ShopMember::factory()->for($second)->staff()->for($this->owner)->create();

    $this->actingAs($this->owner)->get(route('shop.dashboard', $this->shop))
        ->assertOk()
        ->assertSee('data-test="account-switcher"', false)
        ->assertSee(route('account.switch-to-customer'), false)
        ->assertSee(route('shop.dashboard', $second), false)
        ->assertSee(__('shop.switcher.current'))
        ->assertSee(__('shop.switcher.logo'));
});
