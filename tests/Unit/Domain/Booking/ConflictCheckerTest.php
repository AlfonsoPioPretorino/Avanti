<?php

declare(strict_types=1);

use App\Domain\Booking\AvailabilityConflict as C;
use App\Domain\Booking\ConflictChecker;
use App\Domain\Booking\Interval;
use App\Domain\Booking\ShopCalendar;
use App\Domain\Booking\StaffCalendar;
use Carbon\CarbonImmutable;
use Tests\Support\BookingFixtures as F;

// 2027-01-11 is a Monday in winter (CET, UTC+1).

/**
 * @return list<C>
 */
function conflictsAt(ShopCalendar $shop, StaffCalendar $staff, string $localStart, string $localEnd, bool $online, ?CarbonImmutable $now = null): array
{
    $start = F::local($localStart);

    return (new ConflictChecker)->check($shop, $staff, new Interval($start, F::local($localEnd)), $start, $online, $now ?? F::utc('2027-01-01 08:00'));
}

beforeEach(function () {
    $this->shop = F::shop(
        [1 => [['09:00', '13:00'], ['15:00', '19:00']], 2 => [['09:00', '19:00']]],
        closures: [['2027-01-12', '2027-01-12']],
        settings: ['min_lead_time_minutes' => 120, 'booking_horizon_days' => 30],
    );
    // Works later than the shop opens on Monday evenings (warning-only in the editor).
    $this->staff = F::staff(
        working: [1 => [['09:00', '13:00'], ['15:00', '20:00']], 2 => [['09:00', '19:00']]],
        timeOff: [['2027-01-11 15:00', '2027-01-11 16:00']], // 16:00-17:00 local
        appointments: [['2027-01-11 08:00', '2027-01-11 08:45']], // 09:00-09:45 local
    );
});

it('returns nothing when the time fits', function () {
    expect(conflictsAt($this->shop, $this->staff, '2027-01-11 10:00', '2027-01-11 10:30', true))->toBe([])
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 10:00', '2027-01-11 10:30', false))->toBe([]);
});

it('detects an overlap with an active appointment (half-open: touching is fine)', function () {
    expect(conflictsAt($this->shop, $this->staff, '2027-01-11 09:30', '2027-01-11 10:00', false))->toBe([C::Overlap])
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 09:45', '2027-01-11 10:15', false))->toBe([]);
});

it('detects time off', function () {
    expect(conflictsAt($this->shop, $this->staff, '2027-01-11 16:30', '2027-01-11 17:30', false))->toBe([C::TimeOff]);
});

it('detects closures (hours are reported separately)', function () {
    expect(conflictsAt($this->shop, $this->staff, '2027-01-12 10:00', '2027-01-12 10:30', true))->toBe([C::Closure]);
});

it('reports outside opening hours only for online bookings', function () {
    expect(conflictsAt($this->shop, $this->staff, '2027-01-11 19:00', '2027-01-11 19:30', true))->toBe([C::OutsideOpeningHours])
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 19:00', '2027-01-11 19:30', false))->toBe([]);
});

it('reports outside working hours (also across a break)', function () {
    expect(conflictsAt($this->shop, $this->staff, '2027-01-11 20:00', '2027-01-11 20:30', false))->toBe([C::OutsideWorkingHours])
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 12:45', '2027-01-11 15:15', false))->toBe([C::OutsideWorkingHours])
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 12:45', '2027-01-11 15:15', true))->toBe([C::OutsideOpeningHours, C::OutsideWorkingHours]);
});

it('reports past times, and lead time / horizon only online', function () {
    $now = F::local('2027-01-11 10:00');

    expect(conflictsAt($this->shop, $this->staff, '2027-01-11 09:45', '2027-01-11 10:15', false, $now))->toBe([C::Past])
        // Past wins over LeadTime.
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 09:45', '2027-01-11 10:15', true, $now))->toBe([C::Past])
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 11:45', '2027-01-11 12:15', true, $now))->toBe([C::LeadTime])
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 12:00', '2027-01-11 12:30', true, $now))->toBe([])
        ->and(conflictsAt($this->shop, $this->staff, '2027-01-11 11:45', '2027-01-11 12:15', false, $now))->toBe([]);
});

it('allows the horizon day itself and rejects the day after (online only)', function () {
    $now = F::local('2027-01-04 10:00'); // horizon 30 days → last day 2027-02-03 (Wednesday)
    $shop = F::shop(settings: ['booking_horizon_days' => 30, 'min_lead_time_minutes' => 0]);
    $staff = F::staff();

    expect(conflictsAt($shop, $staff, '2027-02-03 10:00', '2027-02-03 10:30', true, $now))->toBe([])
        ->and(conflictsAt($shop, $staff, '2027-02-04 10:00', '2027-02-04 10:30', true, $now))->toBe([C::BeyondHorizon])
        ->and(conflictsAt($shop, $staff, '2027-02-04 10:00', '2027-02-04 10:30', false, $now))->toBe([]);
});

it('rejects intervals spanning local midnight', function () {
    $shop = F::shop([1 => [['00:00', '23:55']], 2 => [['00:00', '23:55']]]);

    expect(conflictsAt($shop, F::staff(), '2027-01-11 23:30', '2027-01-12 00:30', false))->toBe([C::OutsideWorkingHours, C::SpansMidnight])
        // Ending exactly at midnight does not span it (but is outside the 23:55 window).
        ->and(conflictsAt($shop, F::staff(), '2027-01-11 23:30', '2027-01-12 00:00', false))->toBe([C::OutsideWorkingHours]);
});

it('reports a closure on the second day of a midnight-spanning interval', function () {
    $shop = F::shop(closures: [['2027-01-12', '2027-01-12']]);

    expect(conflictsAt($shop, F::staff(), '2027-01-11 23:30', '2027-01-12 00:30', false))->toContain(C::Closure, C::SpansMidnight);
});

it('returns every conflict that applies, in enum declaration order', function () {
    $now = F::local('2027-01-11 10:00');

    expect(conflictsAt($this->shop, $this->staff, '2027-01-11 08:30', '2027-01-11 09:30', true, $now))
        ->toBe([C::Past, C::OutsideOpeningHours, C::OutsideWorkingHours, C::Overlap]);
});

it('handles DST: a spring-forward window holds only real time', function () {
    $shop = F::shop([7 => [['01:00', '04:00']]]);

    // 03:00-04:00 CEST fits; 01:30 + 2h real = 04:30 CEST does not.
    expect(conflictsAt($shop, F::staff(), '2027-03-28 03:00', '2027-03-28 04:00', true))->toBe([])
        ->and((new ConflictChecker)->check($shop, F::staff(), new Interval(F::utc('2027-03-28 00:30'), F::utc('2027-03-28 02:30')), F::utc('2027-03-28 00:30'), true, F::utc('2027-03-01 00:00')))
        ->toBe([C::OutsideOpeningHours, C::OutsideWorkingHours]);
});

it('reports a time-range closure only when the booking touches its range', function () {
    $shop = F::shop(partialClosures: [['2027-01-11', '2027-01-11', '12:00', '14:00']]);

    expect(conflictsAt($shop, F::staff(), '2027-01-11 11:30', '2027-01-11 12:15', false))->toBe([C::Closure])
        ->and(conflictsAt($shop, F::staff(), '2027-01-11 13:45', '2027-01-11 14:30', true))->toBe([C::Closure])
        ->and(conflictsAt($shop, F::staff(), '2027-01-11 11:30', '2027-01-11 12:00', true))->toBe([])
        ->and(conflictsAt($shop, F::staff(), '2027-01-11 14:00', '2027-01-11 14:30', true))->toBe([]);
});
