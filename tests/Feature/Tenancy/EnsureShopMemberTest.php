<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
});

function memberOf(Shop $shop, ?Closure $state = null): User
{
    $factory = ShopMember::factory()->for($shop);
    $member = ($state ? $state($factory) : $factory)->create();

    return $member->user;
}

it('lets an active owner in and sets the current shop', function () {
    $owner = memberOf($this->shop, fn ($f) => $f->owner());

    $this->actingAs($owner)
        ->get(route('shop.dashboard', $this->shop))
        ->assertOk()
        ->assertSee($this->shop->name);

    expect(app(CurrentShop::class)->id())->toBe($this->shop->id)
        ->and(app(CurrentShop::class)->member()?->user_id)->toBe($owner->id);
});

it('lets an active staff member in', function () {
    $this->actingAs(memberOf($this->shop))
        ->get(route('shop.dashboard', $this->shop))
        ->assertOk();
});

it('lets members of a draft shop in (onboarding)', function () {
    $shop = Shop::factory()->create();

    $this->actingAs(memberOf($shop, fn ($f) => $f->owner()))
        ->get(route('shop.dashboard', $shop))
        ->assertOk();
});

it('returns 404 to non-members, exactly like a missing shop', function () {
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get(route('shop.dashboard', $this->shop))->assertNotFound();
    $this->actingAs($stranger)->get('/gestione/does-not-exist')->assertNotFound();
});

it('returns 404 to the owner of another shop', function () {
    $otherOwner = memberOf(Shop::factory()->active()->create(), fn ($f) => $f->owner());

    $this->actingAs($otherOwner)->get(route('shop.dashboard', $this->shop))->assertNotFound();
});

it('returns 404 to inactive members', function () {
    $this->actingAs(memberOf($this->shop, fn ($f) => $f->owner()->inactive()))
        ->get(route('shop.dashboard', $this->shop))
        ->assertNotFound();
});

it('returns 404 for a soft-deleted shop', function () {
    $owner = memberOf($this->shop, fn ($f) => $f->owner());
    $this->shop->delete();

    $this->actingAs($owner)->get('/gestione/'.$this->shop->slug)->assertNotFound();
});

it('returns 403 with a message to members of a suspended shop', function (string $role) {
    $shop = Shop::factory()->suspended()->create();
    $user = memberOf($shop, fn ($f) => $f->{$role}());

    $this->actingAs($user)
        ->get(route('shop.dashboard', $shop))
        ->assertForbidden()
        ->assertSee(__('shop.errors.suspended'));
})->with(['owner', 'staff']);

it('returns 404 to non-members of a suspended shop', function () {
    $shop = Shop::factory()->suspended()->create();

    $this->actingAs(User::factory()->create())->get(route('shop.dashboard', $shop))->assertNotFound();
});

it('logs out blocked users before they reach the shop', function () {
    $owner = memberOf($this->shop, fn ($f) => $f->owner());
    $owner->forceFill(['blocked_at' => now()])->save();

    // LogoutBlockedUser (web group) runs first; EnsureShopMember also denies blocked users as a second line.
    $this->actingAs($owner)->get(route('shop.dashboard', $this->shop))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('gives super admins no implicit access', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->get(route('shop.dashboard', $this->shop))->assertNotFound();
});

it('redirects guests to login', function () {
    $this->get(route('shop.dashboard', $this->shop))->assertRedirect(route('login'));
});

it('redirects unverified users to the verification notice', function () {
    $user = memberOf($this->shop, fn ($f) => $f->owner());
    $user->forceFill(['email_verified_at' => null])->save();

    $this->actingAs($user)->get(route('shop.dashboard', $this->shop))->assertRedirect(route('verification.notice'));
});

it('links staff to the QR page and owners to the settings profile in the shop navigation', function () {
    $owner = memberOf($this->shop, fn ($f) => $f->owner());
    $staff = memberOf($this->shop, fn ($f) => $f->staff());

    $this->actingAs($owner)->get(route('shop.dashboard', $this->shop))
        ->assertSee(route('shop.settings.profile', $this->shop), false);

    $this->actingAs($staff)->get(route('shop.dashboard', $this->shop))
        ->assertDontSee(route('shop.settings.profile', $this->shop), false)
        ->assertSee(route('shop.qr.index', $this->shop), false);
});
