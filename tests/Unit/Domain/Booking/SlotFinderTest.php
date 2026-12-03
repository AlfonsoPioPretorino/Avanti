<?php

declare(strict_types=1);

use App\Domain\Booking\ConflictChecker;
use App\Domain\Booking\ServiceTiming;
use App\Domain\Booking\SlotFinder;
use Carbon\CarbonImmutable;
use Tests\Support\BookingFixtures as F;

// 2027-01-11 is a Monday in winter (CET, UTC+1).

beforeEach(function () {
    $this->finder = new SlotFinder;
    $this->now = F::utc('2027-01-01 08:00');
});

it('offers starts on the slot interval grid that fit the window', function () {
    $slots = $this->finder->find(F::shop([1 => [['09:00', '10:00']]]), [F::staff()], new ServiceTiming(30), '2027-01-11', $this->now);

    expect(F::localStarts($slots))->toBe(['09:00', '09:15', '09:30'])
        ->and($slots[0]->startsAt->format('Y-m-d H:i'))->toBe('2027-01-11 08:00')
        ->and($slots[0]->endsAt->format('H:i'))->toBe('08:30')
        ->and($slots[0]->staffIds)->toBe([1]);
});

it('aligns candidates to the local clock grid, rounding window starts up', function () {
    $shop = F::shop([1 => [['09:10', '11:00']]]);
    // An appointment blocks 09:30-10:20 local.
    $staff = F::staff(appointments: [['2027-01-11 08:30', '2027-01-11 09:20']]);

    expect(F::localStarts($this->finder->find($shop, [$staff], new ServiceTiming(15), '2027-01-11', $this->now)))
        ->toBe(['09:15', '10:30', '10:45']);
});

it('respects the configured slot interval', function () {
    $shop = F::shop([1 => [['09:00', '10:00']]], settings: ['slot_interval_minutes' => 30]);

    expect(F::localStarts($this->finder->find($shop, [F::staff()], new ServiceTiming(20), '2027-01-11', $this->now)))
        ->toBe(['09:00', '09:30']);
});

it('keeps buffers inside the window at both edges', function () {
    $shop = F::shop([1 => [['09:00', '10:00']]]);
    $slots = $this->finder->find($shop, [F::staff()], new ServiceTiming(30, 10, 10), '2027-01-11', $this->now);

    // 09:00 would need 08:50; 09:30 would block until 10:10.
    expect(F::localStarts($slots))->toBe(['09:15'])
        ->and($slots[0]->blockedStartsAt->setTimezone(F::TZ)->format('H:i'))->toBe('09:05')
        ->and($slots[0]->blockedEndsAt->setTimezone(F::TZ)->format('H:i'))->toBe('09:55');
});

it('lets buffers touch appointments but not overlap them', function () {
    $shop = F::shop([1 => [['09:00', '12:00']]]);
    // Busy 10:00-10:30 local.
    $staff = F::staff(appointments: [['2027-01-11 09:00', '2027-01-11 09:30']]);

    expect(F::localStarts($this->finder->find($shop, [$staff], new ServiceTiming(30, 0, 15), '2027-01-11', $this->now)))
        ->toBe(['09:00', '09:15', '10:30', '10:45', '11:00', '11:15']);
});

it('uses multiple ranges and does not offer slots across the break', function () {
    $shop = F::shop([1 => [['09:00', '10:00'], ['11:00', '12:00']]], settings: ['slot_interval_minutes' => 30]);

    expect(F::localStarts($this->finder->find($shop, [F::staff()], new ServiceTiming(60), '2027-01-11', $this->now)))
        ->toBe(['09:00', '11:00']);
});

it('skips time off partially overlapping the window', function () {
    $staff = F::staff(timeOff: [['2027-01-11 08:30', '2027-01-11 09:00']]); // 09:30-10:00 local
    $shop = F::shop([1 => [['09:00', '11:00']]], settings: ['slot_interval_minutes' => 30]);

    expect(F::localStarts($this->finder->find($shop, [$staff], new ServiceTiming(30), '2027-01-11', $this->now)))
        ->toBe(['09:00', '10:00', '10:30']);
});

it('offers nothing on closures', function () {
    $shop = F::shop(closures: [['2027-01-10', '2027-01-12']]);

    expect($this->finder->find($shop, [F::staff()], new ServiceTiming(30), '2027-01-11', $this->now))->toBe([]);
});

it('never offers a 02:xx slot on the spring-forward day (2027-03-28)', function () {
    $shop = F::shop([7 => [['01:00', '04:00']]], settings: ['slot_interval_minutes' => 30]);
    $slots = $this->finder->find($shop, [F::staff()], new ServiceTiming(30), '2027-03-28', $this->now);

    expect(F::localStarts($slots))->toBe(['01:00', '01:30', '03:00', '03:30'])
        ->and(F::utcStarts($slots))->toBe(['00:00', '00:30', '01:00', '01:30']);
});

it('offers both 02:xx occurrences on the fall-back day without duplicate UTC slots (2027-10-31)', function () {
    $shop = F::shop([7 => [['01:00', '04:00']]], settings: ['slot_interval_minutes' => 30]);
    $slots = $this->finder->find($shop, [F::staff()], new ServiceTiming(30), '2027-10-31', $this->now);

    $utc = array_map(fn ($s): string => $s->startsAt->format('Y-m-d H:i'), $slots);

    expect(F::localStarts($slots))->toBe(['01:00', '01:30', '02:00', '02:30', '02:00', '02:30', '03:00', '03:30'])
        ->and($utc)->toBe(array_values(array_unique($utc)))
        ->and($utc)->toBe([
            '2027-10-30 23:00', '2027-10-30 23:30', '2027-10-31 00:00', '2027-10-31 00:30',
            '2027-10-31 01:00', '2027-10-31 01:30', '2027-10-31 02:00', '2027-10-31 02:30',
        ])
        // Displayed with the right offsets: the first 02:00 is CEST, the second CET.
        ->and($slots[2]->startsAt->setTimezone(F::TZ)->format('H:i T'))->toBe('02:00 CEST')
        ->and($slots[4]->startsAt->setTimezone(F::TZ)->format('H:i T'))->toBe('02:00 CET');
});

it('does not let a slot overlap across the fall-back hour', function () {
    // A 90-minute service starting 01:30 CEST ends at 02:00 CET (real 90 minutes).
    $shop = F::shop([7 => [['01:00', '04:00']]], settings: ['slot_interval_minutes' => 30]);
    $slots = $this->finder->find($shop, [F::staff()], new ServiceTiming(90), '2027-10-31', $this->now);

    foreach ($slots as $slot) {
        expect($slot->endsAt->diffInMinutes($slot->startsAt, true))->toEqual(90.0);
    }

    expect(F::localStarts($slots))->toBe(['01:00', '01:30', '02:00', '02:30', '02:00', '02:30']);
});

it('discards slots before now + lead time, also inside the current window', function () {
    $shop = F::shop([1 => [['09:00', '13:00']]], settings: ['min_lead_time_minutes' => 60]);
    $now = F::local('2027-01-11 10:07');

    expect(F::localStarts($this->finder->find($shop, [F::staff()], new ServiceTiming(30), '2027-01-11', $now)))
        ->toBe(['11:15', '11:30', '11:45', '12:00', '12:15', '12:30'])
        ->and(F::localStarts($this->finder->find($shop, [F::staff()], new ServiceTiming(30), '2027-01-11', F::local('2027-01-11 10:15'))))
        ->toContain('11:15');
});

it('offers nothing on past days and stops after the horizon day (inclusive)', function () {
    $shop = F::shop(settings: ['booking_horizon_days' => 7]);
    $now = F::local('2027-01-11 07:00');
    $find = fn (string $date) => $this->finder->find($shop, [F::staff()], new ServiceTiming(30), $date, $now);

    expect($find('2027-01-10'))->toBe([])
        ->and($find('2027-01-11'))->not->toBe([])
        ->and($find('2027-01-18'))->not->toBe([])
        ->and($find('2027-01-19'))->toBe([]);
});

it('uses the shop-local "today" for the horizon (late evening UTC is already tomorrow in Rome)', function () {
    $shop = F::shop(settings: ['booking_horizon_days' => 1]);
    $now = F::utc('2027-01-11 23:30'); // 00:30 on 2027-01-12 in Rome

    expect($this->finder->find($shop, [F::staff()], new ServiceTiming(30), '2027-01-11', $now))->toBe([])
        ->and($this->finder->find($shop, [F::staff()], new ServiceTiming(30), '2027-01-13', $now))->not->toBe([]);
});

it('unions slots across staff for "anyone" with staff in fair order', function () {
    $shop = F::shop([1 => [['09:00', '10:00']]], settings: ['slot_interval_minutes' => 30]);
    $anna = F::staff(1, working: [1 => [['09:00', '10:00']]], sortOrder: 2);
    // Bruno works only 09:30-10:00 and has one appointment that day (outside the window).
    $bruno = F::staff(2, working: [1 => [['09:30', '18:00']]], appointments: [['2027-01-11 12:00', '2027-01-11 12:30']], sortOrder: 1);
    $carla = F::staff(3, working: [1 => [['09:00', '10:00']]], sortOrder: 1);

    $slots = $this->finder->find($shop, [$anna, $bruno, $carla], new ServiceTiming(30), '2027-01-11', $this->now);

    expect(F::localStarts($slots))->toBe(['09:00', '09:30'])
        ->and($slots[0]->staffIds)->toBe([3, 1])
        // Carla and Anna have 0 appointments (Carla first: lower sort_order); Bruno has 1.
        ->and($slots[1]->staffIds)->toBe([3, 1, 2]);
});

it('breaks fair-order ties by sort_order then id', function () {
    $shop = F::shop();
    $order = SlotFinder::fairOrder($shop, [F::staff(5, sortOrder: 1), F::staff(4, sortOrder: 1), F::staff(9, sortOrder: 0)], '2027-01-11');

    expect(array_map(fn ($s) => $s->memberId, $order))->toBe([9, 4, 5]);
});

it('counts only appointments starting on that local day for fairness', function () {
    $shop = F::shop();
    // 23:30 UTC on 2027-01-10 is 00:30 on 2027-01-11 in Rome; 23:30 UTC on 2027-01-11 is already the 12th.
    $a = F::staff(1, appointments: [['2027-01-10 23:30', '2027-01-11 00:00']]);
    $b = F::staff(2, appointments: [['2027-01-11 23:30', '2027-01-12 00:00']], sortOrder: 5);

    expect(array_map(fn ($s) => $s->memberId, SlotFinder::fairOrder($shop, [$a, $b], '2027-01-11')))->toBe([2, 1]);
});

it('builds a local grid without non-existent and with doubled local times', function () {
    expect(SlotFinder::localGrid('2027-01-11', F::TZ, 60))->toHaveCount(24)
        ->and(SlotFinder::localGrid('2027-03-28', F::TZ, 60))->toHaveCount(23)
        ->and(SlotFinder::localGrid('2027-10-31', F::TZ, 60))->toHaveCount(25)
        ->and(SlotFinder::localGrid('2027-01-11', F::TZ, 15))->toHaveCount(96);

    expect(fn () => SlotFinder::localGrid('2027-01-11', F::TZ, 0))->toThrow(InvalidArgumentException::class);
});

it('offers only slots that the conflict checker accepts', function (string $date, CarbonImmutable $now) {
    $shop = F::shop([1 => [['09:00', '13:00'], ['14:30', '19:00']], 7 => [['01:00', '04:00']]], settings: ['min_lead_time_minutes' => 30]);
    $staff = F::staff(
        working: [1 => [['08:00', '12:00'], ['15:00', '20:00']], 7 => [['00:30', '05:00']]],
        timeOff: [['2027-01-11 10:10', '2027-01-11 10:20']],
        appointments: [['2027-01-11 15:05', '2027-01-11 15:50']],
    );
    $timing = new ServiceTiming(25, 5, 10);
    $checker = new ConflictChecker;

    $slots = $this->finder->find($shop, [$staff], $timing, $date, $now);
    expect($slots)->not->toBe([]);

    foreach ($slots as $slot) {
        expect($checker->check($shop, $staff, $timing->blockedFor($slot->startsAt), $slot->startsAt, true, $now))->toBe([]);
    }

    // And every grid start NOT offered is rejected by the checker.
    $offered = array_map(fn ($s) => $s->startsAt->getTimestamp(), $slots);
    foreach (SlotFinder::localGrid($date, F::TZ, 15) as $start) {
        if (! in_array($start->getTimestamp(), $offered, true)) {
            expect($checker->check($shop, $staff, $timing->blockedFor($start), $start, true, $now))->not->toBe([]);
        }
    }
})->with([
    'winter monday' => ['2027-01-11', F::local('2027-01-11 09:40')],
    'spring forward' => ['2027-03-28', F::utc('2027-03-20 08:00')],
    'fall back' => ['2027-10-31', F::utc('2027-10-20 08:00')],
]);
