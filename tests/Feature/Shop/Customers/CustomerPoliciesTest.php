<?php

declare(strict_types=1);

use App\Enums\StaffPermission;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->guest = Customer::factory()->for($this->shop)->create();
    $this->registered = Customer::factory()->for($this->shop)->forUser()->create();

    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->manager = ShopMember::factory()->for($this->shop)
        ->withPermissions([StaffPermission::ManageCustomers])->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->withPermissions([])->create()->user;
    $this->inactive = ShopMember::factory()->for($this->shop)->inactive()
        ->withPermissions([StaffPermission::ManageCustomers])->create()->user;
    $this->outsider = User::factory()->create();

    $otherShop = Shop::factory()->active()->create();
    $this->otherOwner = ShopMember::factory()->for($otherShop)->owner()->create()->user;
});

dataset('customer actors', [
    'owner' => ['owner', true, true],
    'staff with manage_customers' => ['manager', true, true],
    'staff without manage_customers' => ['staff', true, false],
    'inactive staff' => ['inactive', false, false],
    'non-member' => ['outsider', false, false],
    'other shop owner' => ['otherOwner', false, false],
]);

it('authorises customer abilities', function (string $actor, bool $isMember, bool $canEditNotes) {
    $gate = Gate::forUser($this->{$actor});

    expect($gate->allows('viewAny', [Customer::class, $this->shop]))->toBe($isMember)
        ->and($gate->allows('view', $this->guest))->toBe($isMember)
        ->and($gate->allows('create', [Customer::class, $this->shop]))->toBe($isMember)
        ->and($gate->allows('update', $this->guest))->toBe($isMember)
        ->and($gate->allows('updateNotes', $this->guest))->toBe($canEditNotes)
        ->and($gate->allows('updateNotes', $this->registered))->toBe($canEditNotes);
})->with('customer actors');

it('never lets the shop edit the contact data of a customer with an account', function (string $actor) {
    expect(Gate::forUser($this->{$actor})->allows('update', $this->registered))->toBeFalse();
})->with(['owner', 'manager', 'staff']);

it('uses the customer own shop, not the one passed around', function () {
    $foreign = Customer::factory()->create();

    expect(Gate::forUser($this->owner)->allows('view', $foreign))->toBeFalse()
        ->and(Gate::forUser($this->owner)->allows('updateNotes', $foreign))->toBeFalse()
        ->and(Gate::forUser($this->owner)->allows('update', $foreign))->toBeFalse();
});
