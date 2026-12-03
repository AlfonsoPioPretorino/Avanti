<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Enums\ShopRole;
use App\Enums\StaffPermission;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create();
    $this->owner = $this->ownerMember->user;
    $this->staff = $this->staffMember->user;

    $this->otherShop = Shop::factory()->active()->create();
    $this->otherOwnerMember = ShopMember::factory()->for($this->otherShop)->owner()->create();
    $this->otherOwner = $this->otherOwnerMember->user;
});

dataset('actors', [
    'owner' => ['owner', true, true],
    'staff' => ['staff', true, false],
    'other shop owner' => ['otherOwner', false, false],
]);

it('authorises shop abilities', function (string $actor, bool $canView, bool $canManage) {
    $user = $this->{$actor};

    expect(Gate::forUser($user)->allows('view', $this->shop))->toBe($canView)
        ->and(Gate::forUser($user)->allows('update', $this->shop))->toBe($canManage)
        ->and(Gate::forUser($user)->allows('delete', $this->shop))->toBe($canManage)
        ->and(Gate::forUser($user)->allows('manageMembers', $this->shop))->toBe($canManage);
})->with('actors');

it('authorises shop member abilities', function (string $actor, bool $canView, bool $canManage) {
    $user = $this->{$actor};
    $gate = Gate::forUser($user);

    expect($gate->allows('viewAny', [ShopMember::class, $this->shop]))->toBe($canView)
        ->and($gate->allows('view', $this->staffMember))->toBe($canView)
        ->and($gate->allows('create', [ShopMember::class, $this->shop]))->toBe($canManage)
        ->and($gate->allows('update', $this->staffMember))->toBe($canManage)
        ->and($gate->allows('demote', $this->staffMember))->toBe($canManage)
        ->and($gate->allows('delete', $this->staffMember))->toBe($canManage);
})->with('actors');

it('checks the model shop_id even when the current shop is the attacker own shop', function () {
    // The other owner is "inside" their own shop; the target belongs to a different shop.
    app(CurrentShop::class)->set($this->otherShop);

    expect(Gate::forUser($this->otherOwner)->allows('update', $this->staffMember))->toBeFalse()
        ->and(Gate::forUser($this->otherOwner)->allows('delete', $this->staffMember))->toBeFalse();
});

it('never lets anyone remove or demote the last owner', function () {
    $gate = Gate::forUser($this->owner);

    expect($this->ownerMember->isLastOwner())->toBeTrue()
        ->and($gate->allows('delete', $this->ownerMember))->toBeFalse()
        ->and($gate->allows('demote', $this->ownerMember))->toBeFalse()
        ->and($gate->allows('update', $this->ownerMember))->toBeTrue();
});

it('allows removing an owner when another active owner exists', function () {
    ShopMember::factory()->for($this->shop)->owner()->create();

    expect($this->ownerMember->isLastOwner())->toBeFalse()
        ->and(Gate::forUser($this->owner)->allows('delete', $this->ownerMember))->toBeTrue();
});

it('does not count inactive owners when protecting the last owner', function () {
    ShopMember::factory()->for($this->shop)->owner()->inactive()->create();

    expect(Gate::forUser($this->owner)->allows('delete', $this->ownerMember))->toBeFalse();
});

it('denies inactive members and blocked users', function () {
    $this->staffMember->update(['is_active' => false]);
    $this->owner->forceFill(['blocked_at' => now()])->save();

    expect(Gate::forUser($this->staff)->allows('view', $this->shop))->toBeFalse()
        ->and(Gate::forUser($this->owner)->allows('update', $this->shop))->toBeFalse();
});

it('gives super admins no shop abilities', function () {
    $admin = User::factory()->superAdmin()->create();

    expect(Gate::forUser($admin)->allows('view', $this->shop))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $this->staffMember))->toBeFalse();
});

it('grants owners every permission and staff only the toggled ones', function () {
    expect($this->ownerMember->hasPermission(StaffPermission::ManageServices))->toBeTrue()
        ->and($this->staffMember->hasPermission(StaffPermission::ManageCustomers))->toBeTrue()
        ->and($this->staffMember->hasPermission(StaffPermission::ManageServices))->toBeFalse()
        ->and($this->staffMember->role)->toBe(ShopRole::Staff)
        ->and($this->staffMember->isOwner())->toBeFalse();

    $this->staffMember->update(['is_active' => false]);

    expect($this->staffMember->hasPermission(StaffPermission::ManageCustomers))->toBeFalse();
});
