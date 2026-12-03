<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Domain\Tenancy\MissingShopContextException;
use App\Enums\ShopRole;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;

beforeEach(function () {
    $this->shopA = Shop::factory()->active()->create();
    $this->shopB = Shop::factory()->active()->create();
    ShopMember::factory()->count(2)->for($this->shopA)->create();
    ShopMember::factory()->count(3)->for($this->shopB)->create();
});

it('does not scope queries when no current shop is set', function () {
    expect(ShopMember::count())->toBe(5);
});

it('scopes queries to the current shop when set', function () {
    app(CurrentShop::class)->set($this->shopA);

    expect(ShopMember::count())->toBe(2)
        ->and(ShopMember::pluck('shop_id')->unique()->all())->toBe([$this->shopA->id])
        ->and(ShopMember::find(ShopMember::withoutGlobalScopes()->where('shop_id', $this->shopB->id)->value('id')))->toBeNull();
});

it('stops scoping after clear', function () {
    $current = app(CurrentShop::class);
    $current->set($this->shopA);
    $current->clear();

    expect(ShopMember::count())->toBe(5)->and($current->id())->toBeNull();
});

it('restores the previous shop after runAs', function () {
    $current = app(CurrentShop::class);
    $current->set($this->shopA);

    $count = $current->runAs($this->shopB, fn () => ShopMember::count());

    expect($count)->toBe(3)->and($current->id())->toBe($this->shopA->id);
});

it('fills shop_id from the current shop on create', function () {
    app(CurrentShop::class)->set($this->shopA);

    $member = new ShopMember(['display_name' => 'Gino', 'calendar_color' => '#C2372E']);
    $member->role = ShopRole::Staff;
    $member->save();

    expect($member->shop_id)->toBe($this->shopA->id);
});

it('throws when creating without shop_id and without a current shop', function () {
    $member = new ShopMember(['display_name' => 'Gino', 'calendar_color' => '#C2372E']);
    $member->role = ShopRole::Staff;
    $member->save();
})->throws(MissingShopContextException::class);

it('throws when creating a row for another shop than the current one', function () {
    app(CurrentShop::class)->set($this->shopA);

    ShopMember::factory()->for($this->shopB)->create();
})->throws(MissingShopContextException::class);

it('keeps the user own memberships visible across shops', function () {
    $user = User::factory()->create();
    ShopMember::factory()->for($this->shopA)->for($user)->create();
    ShopMember::factory()->for($this->shopB)->for($user)->owner()->create();

    app(CurrentShop::class)->set($this->shopA);

    expect($user->memberships()->count())->toBe(2)
        ->and($user->shops()->pluck('shops.id')->sort()->values()->all())->toBe([$this->shopA->id, $this->shopB->id])
        ->and($user->isOwnerOf($this->shopB))->toBeTrue()
        ->and($user->isOwnerOf($this->shopA))->toBeFalse();
});

it('ignores inactive memberships', function () {
    $user = User::factory()->create();
    ShopMember::factory()->for($this->shopA)->for($user)->inactive()->create();

    expect($user->membershipFor($this->shopA))->toBeNull()
        ->and($user->shops()->count())->toBe(0);
});
