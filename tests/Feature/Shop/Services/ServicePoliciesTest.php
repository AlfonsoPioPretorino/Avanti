<?php

declare(strict_types=1);

use App\Enums\StaffPermission;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->service = Service::factory()->for($this->shop)->create();
    $this->category = ServiceCategory::factory()->for($this->shop)->create();

    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->manager = ShopMember::factory()->for($this->shop)
        ->withPermissions([StaffPermission::ManageServices])->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
    $this->inactiveManager = ShopMember::factory()->for($this->shop)->inactive()
        ->withPermissions([StaffPermission::ManageServices])->create()->user;

    $otherShop = Shop::factory()->active()->create();
    $this->otherOwner = ShopMember::factory()->for($otherShop)->owner()->create()->user;
});

dataset('service actors', [
    'owner' => ['owner', true, true],
    'staff with manage_services' => ['manager', true, true],
    'staff without manage_services' => ['staff', true, false],
    'inactive staff with manage_services' => ['inactiveManager', false, false],
    'other shop owner' => ['otherOwner', false, false],
]);

it('authorises service abilities', function (string $actor, bool $canView, bool $canManage) {
    $gate = Gate::forUser($this->{$actor});

    expect($gate->allows('viewAny', [Service::class, $this->shop]))->toBe($canView)
        ->and($gate->allows('view', $this->service))->toBe($canView)
        ->and($gate->allows('create', [Service::class, $this->shop]))->toBe($canManage)
        ->and($gate->allows('reorder', [Service::class, $this->shop]))->toBe($canManage)
        ->and($gate->allows('update', $this->service))->toBe($canManage)
        ->and($gate->allows('delete', $this->service))->toBe($canManage);
})->with('service actors');

it('authorises service category abilities', function (string $actor, bool $canView, bool $canManage) {
    $gate = Gate::forUser($this->{$actor});

    expect($gate->allows('viewAny', [ServiceCategory::class, $this->shop]))->toBe($canView)
        ->and($gate->allows('create', [ServiceCategory::class, $this->shop]))->toBe($canManage)
        ->and($gate->allows('update', $this->category))->toBe($canManage)
        ->and($gate->allows('delete', $this->category))->toBe($canManage);
})->with('service actors');
