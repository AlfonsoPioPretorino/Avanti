<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Models\Closure;
use App\Models\OpeningHour;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create();
    $this->staff = $this->staffMember->user;
    $this->colleague = ShopMember::factory()->for($this->shop)->staff()->create();

    $this->otherShop = Shop::factory()->active()->create();
    $this->otherOwner = ShopMember::factory()->for($this->otherShop)->owner()->create()->user;

    $this->closure = Closure::factory()->for($this->shop)->create();
    $this->timeOff = TimeOff::factory()->forMember($this->staffMember)->create();
});

it('authorises hours and closures by role and shop', function (string $actor, array $expected) {
    $gate = Gate::forUser($this->{$actor});

    expect([
        'opening.view' => $gate->allows('viewAny', [OpeningHour::class, $this->shop]),
        'opening.update' => $gate->allows('update', [OpeningHour::class, $this->shop]),
        'closures.view' => $gate->allows('viewAny', [Closure::class, $this->shop]),
        'closures.create' => $gate->allows('create', [Closure::class, $this->shop]),
        'closures.delete' => $gate->allows('delete', $this->closure),
        'own.hours.view' => $gate->allows('view', [WorkingHour::class, $this->staffMember]),
        'own.hours.manage' => $gate->allows('manage', [WorkingHour::class, $this->staffMember]),
        'colleague.hours.view' => $gate->allows('view', [WorkingHour::class, $this->colleague]),
        'own.timeoff.view' => $gate->allows('viewAny', [TimeOff::class, $this->staffMember]),
        'own.timeoff.create' => $gate->allows('create', [TimeOff::class, $this->staffMember]),
        'own.timeoff.delete' => $gate->allows('delete', $this->timeOff),
        'colleague.timeoff.view' => $gate->allows('viewAny', [TimeOff::class, $this->colleague]),
    ])->toBe($expected);
})->with([
    'owner' => ['owner', [
        'opening.view' => true, 'opening.update' => true, 'closures.view' => true, 'closures.create' => true,
        'closures.delete' => true, 'own.hours.view' => true, 'own.hours.manage' => true, 'colleague.hours.view' => true,
        'own.timeoff.view' => true, 'own.timeoff.create' => true, 'own.timeoff.delete' => true, 'colleague.timeoff.view' => true,
    ]],
    // "own" = the staff member's own records.
    'staff' => ['staff', [
        'opening.view' => true, 'opening.update' => false, 'closures.view' => true, 'closures.create' => false,
        'closures.delete' => false, 'own.hours.view' => true, 'own.hours.manage' => false, 'colleague.hours.view' => false,
        'own.timeoff.view' => true, 'own.timeoff.create' => false, 'own.timeoff.delete' => false, 'colleague.timeoff.view' => false,
    ]],
    'other shop owner' => ['otherOwner', [
        'opening.view' => false, 'opening.update' => false, 'closures.view' => false, 'closures.create' => false,
        'closures.delete' => false, 'own.hours.view' => false, 'own.hours.manage' => false, 'colleague.hours.view' => false,
        'own.timeoff.view' => false, 'own.timeoff.create' => false, 'own.timeoff.delete' => false, 'colleague.timeoff.view' => false,
    ]],
]);

it('uses the record shop_id even inside the attacker own shop context', function () {
    app(CurrentShop::class)->set($this->otherShop);

    expect(Gate::forUser($this->otherOwner)->allows('delete', $this->closure))->toBeFalse()
        ->and(Gate::forUser($this->otherOwner)->allows('delete', $this->timeOff))->toBeFalse()
        ->and(Gate::forUser($this->otherOwner)->allows('manage', [WorkingHour::class, $this->staffMember]))->toBeFalse();
});

it('denies inactive staff', function () {
    $this->staffMember->update(['is_active' => false]);

    expect(Gate::forUser($this->staff)->allows('view', [WorkingHour::class, $this->staffMember]))->toBeFalse();
});
