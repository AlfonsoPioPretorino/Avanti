<?php

declare(strict_types=1);

use App\Domain\Booking\Availability;
use App\Domain\Booking\AvailabilityConflict as C;
use App\Domain\Tenancy\CurrentShop;
use App\Models\Appointment;
use App\Models\Closure;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Tests\Support\BookingFixtures as F;
use Tests\Support\BookingWorld as W;

beforeEach(function () {
    $this->w = W::create();
    $this->availability = app(Availability::class);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('lists the slots of one member for a day', function () {
    $w = $this->w;
    WorkingHour::factory()->forMember($w->anna)->on(1, '09:00:00', '11:00:00')->create();

    $slots = $this->availability->slotsForDay($w->shop, $w->service, $w->anna, W::DAY);

    // 30 min + 10 min buffer after must end by 11:00.
    expect(F::localStarts($slots))->toBe(['09:00', '09:15', '09:30', '09:45', '10:00', '10:15'])
        ->and($slots[0]->staffIds)->toBe([$w->anna->id])
        ->and($slots[0]->blockedEndsAt->equalTo(W::at('09:40')))->toBeTrue();
});

it('unions "anyone" slots and orders staff fairly', function () {
    $w = $this->w;
    WorkingHour::factory()->forMember($w->anna)->on(1, '09:00:00', '11:00:00')->create();
    // Anna already has an appointment that day, Bruno none: Bruno comes first.
    Appointment::factory()->forMember($w->anna)->forService($w->service)->forCustomer($w->customer)->at(W::at('09:00'))->create();

    $slots = $this->availability->slotsForDay($w->shop, $w->service, null, W::DAY);
    $byTime = collect($slots)->keyBy(fn ($s) => $s->startsAt->setTimezone('Europe/Rome')->format('H:i'));

    expect($byTime['09:00']->staffIds)->toBe([$w->bruno->id])
        ->and($byTime['09:30']->staffIds)->toBe([$w->bruno->id, $w->anna->id])
        ->and($byTime['17:15']->staffIds)->toBe([$w->bruno->id])
        ->and($byTime->has('17:30'))->toBeFalse();
});

it('offers nothing for inactive, deleted or foreign services and ineligible members', function () {
    $w = $this->w;
    $other = ShopMember::factory()->for($w->shop)->create();

    $inactive = Service::factory()->for($w->shop)->inactive()->create();
    $w->assign($w->anna, $inactive);
    $deleted = Service::factory()->for($w->shop)->create();
    $w->assign($w->anna, $deleted);
    $deleted->delete();

    $foreignShop = Shop::factory()->active()->create();

    expect($this->availability->slotsForDay($w->shop, $inactive, null, W::DAY))->toBe([])
        ->and($this->availability->slotsForDay($w->shop, $deleted, null, W::DAY))->toBe([])
        ->and($this->availability->slotsForDay($w->shop, $w->service, $other, W::DAY))->toBe([])
        ->and($this->availability->slotsForDay($foreignShop, $w->service, null, W::DAY))->toBe([]);
});

it('respects lead time from the current moment and the horizon', function () {
    $w = $this->w;
    CarbonImmutable::setTestNow(W::at('10:20'));

    expect(F::localStarts($this->availability->slotsForDay($w->shop, $w->service, $w->anna, W::DAY))[0])->toBe('11:30')
        ->and($this->availability->slotsForDay($w->shop, $w->service, $w->anna, '2027-03-12'))->not->toBe([])
        ->and($this->availability->slotsForDay($w->shop, $w->service, $w->anna, '2027-03-13'))->toBe([]);
});

it('accepts an explicit now', function () {
    $w = $this->w;

    expect(F::localStarts($this->availability->slotsForDay($w->shop, $w->service, $w->anna, W::DAY, W::at('16:00')))[0])->toBe('17:00')
        ->and($this->availability->slotsForDay($w->shop, $w->service, $w->anna, W::DAY, W::at('17:00')))->toBe([]);
});

it('marks days with availability for a calendar strip', function () {
    $w = $this->w;
    Closure::factory()->for($w->shop)->between('2027-01-12', '2027-01-12')->create();
    TimeOff::factory()->forMember($w->anna)->create(['starts_at' => W::at('2027-01-13 00:00'), 'ends_at' => W::at('2027-01-14 00:00')]);

    $days = $this->availability->daysWithAvailability($w->shop, $w->service, $w->anna, '2027-01-02', 14);

    expect($days)->toHaveCount(14)
        ->and(array_key_first($days))->toBe('2027-01-02')
        ->and($days['2027-01-02'])->toBeFalse()   // past
        ->and($days['2027-01-03'])->toBeFalse()   // past (Sunday too)
        ->and($days['2027-01-04'])->toBeTrue()    // today, after lead time
        ->and($days['2027-01-10'])->toBeFalse()   // Sunday, closed
        ->and($days['2027-01-11'])->toBeTrue()
        ->and($days['2027-01-12'])->toBeFalse()   // closure
        ->and($days['2027-01-13'])->toBeFalse()   // time off
        ->and($days['2027-01-15'])->toBeTrue();
});

it('loads the strip in at most 5 queries', function () {
    $w = $this->w;
    DB::enableQueryLog();
    $this->availability->daysWithAvailability($w->shop, $w->service, null, '2027-01-04', 14);

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(5);
});

it('reports conflicts for a manual booking (working hours only)', function () {
    $w = $this->w;
    WorkingHour::factory()->forMember($w->anna)->on(1, '08:00:00', '20:00:00')->create();
    Appointment::factory()->forMember($w->anna)->forService($w->service)->forCustomer($w->customer)->at(W::at('10:00'), 30, 0, 10)->create();

    expect($this->availability->conflictsFor($w->anna, W::at('08:00'), W::at('08:30'), false))->toBe([])
        ->and($this->availability->conflictsFor($w->anna, W::at('08:00'), W::at('08:30'), true))->toBe([C::OutsideOpeningHours])
        ->and($this->availability->conflictsFor($w->anna, W::at('10:30'), W::at('11:00'), false))->toBe([C::Overlap])
        ->and($this->availability->conflictsFor($w->anna, W::at('10:40'), W::at('11:10'), false))->toBe([])
        ->and($this->availability->conflictsFor($w->anna, W::at('19:30'), W::at('20:30'), false))->toBe([C::OutsideWorkingHours]);
});

it('excludes the appointment being rescheduled', function () {
    $w = $this->w;
    $appointment = Appointment::factory()->forMember($w->anna)->forService($w->service)->forCustomer($w->customer)->at(W::at('10:00'))->create();

    expect($this->availability->conflictsFor($w->anna, W::at('10:15'), W::at('10:45'), false))->toBe([C::Overlap])
        ->and($this->availability->conflictsFor($w->anna, W::at('10:15'), W::at('10:45'), false, $appointment->id))->toBe([]);
});

it('reports closures, time off, the past, lead time and horizon', function () {
    $w = $this->w;
    Closure::factory()->for($w->shop)->between('2027-01-12', '2027-01-12')->create();
    TimeOff::factory()->forMember($w->anna)->create(['starts_at' => W::at('15:00'), 'ends_at' => W::at('16:00')]);

    expect($this->availability->conflictsFor($w->anna, W::at('2027-01-12 10:00'), W::at('2027-01-12 10:30'), false))->toBe([C::Closure])
        ->and($this->availability->conflictsFor($w->anna, W::at('15:30'), W::at('16:30'), false))->toBe([C::TimeOff])
        ->and($this->availability->conflictsFor($w->anna, W::at('2027-01-04 08:00'), W::at('2027-01-04 08:30'), false))->toContain(C::Past)
        ->and($this->availability->conflictsFor($w->anna, W::at('2027-01-04 09:30'), W::at('2027-01-04 10:00'), true))->toBe([C::LeadTime])
        ->and($this->availability->conflictsFor($w->anna, W::at('2027-01-04 09:30'), W::at('2027-01-04 10:00'), false))->toBe([])
        ->and($this->availability->conflictsFor($w->anna, W::at('2027-03-15 10:00'), W::at('2027-03-15 10:30'), true))->toBe([C::BeyondHorizon]);
});

it('works inside a shop context too', function () {
    $w = $this->w;

    $slots = app(CurrentShop::class)->runAs($w->shop, fn () => $this->availability->slotsForDay($w->shop, $w->service, null, W::DAY));

    expect($slots)->not->toBe([]);
});

it('applies a time-range closure to slots and conflicts on that day only', function () {
    $w = $this->w;
    Closure::factory()->for($w->shop)->between('2027-01-12', '2027-01-12')->hours('12:00', '15:00')->create();

    $slots = F::localStarts($this->availability->slotsForDay($w->shop, $w->service, $w->anna, '2027-01-12'));

    // 30 min + 10 min buffer after: 11:15 is the last start before the closure.
    expect($slots)->toContain('11:15')
        ->not->toContain('11:30')
        ->not->toContain('12:00')
        ->not->toContain('14:30')
        ->toContain('15:00')
        ->and($this->availability->daysWithAvailability($w->shop, $w->service, $w->anna, '2027-01-12', 1)['2027-01-12'])->toBeTrue()
        ->and($this->availability->conflictsFor($w->anna, W::at('2027-01-12 14:00'), W::at('2027-01-12 14:30'), false))->toBe([C::Closure])
        ->and($this->availability->conflictsFor($w->anna, W::at('2027-01-12 15:00'), W::at('2027-01-12 15:30'), false))->toBe([]);
});
