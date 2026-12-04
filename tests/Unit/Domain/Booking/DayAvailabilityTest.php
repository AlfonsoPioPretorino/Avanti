<?php

declare(strict_types=1);

use App\Domain\Booking\DayAvailability;
use App\Domain\Booking\Interval;
use App\Domain\Booking\IntervalSet;
use Tests\Support\BookingFixtures as F;

// 2027-01-11 is a Monday in winter (CET, UTC+1): local 09:00 = 08:00 UTC.

/**
 * @return list<string> local "H:i-H:i" ranges (Europe/Rome)
 */
function localRanges(IntervalSet $set): array
{
    return array_map(
        fn (Interval $i): string => $i->start->setTimezone(F::TZ)->format('H:i').'-'.$i->end->setTimezone(F::TZ)->format('H:i'),
        $set->intervals(),
    );
}

it('uses the opening hours when the member has no working hours (inheritance)', function () {
    $free = DayAvailability::free(F::shop([1 => [['09:00', '13:00'], ['15:00', '19:00']]]), F::staff(), '2027-01-11', online: true);

    expect(localRanges($free))->toBe(['09:00-13:00', '15:00-19:00'])
        ->and($free->intervals()[0]->start->format('Y-m-d H:i'))->toBe('2027-01-11 08:00');
});

it('intersects working hours with opening hours for online bookings only', function () {
    $shop = F::shop([1 => [['09:00', '13:00'], ['15:00', '19:00']]]);
    $staff = F::staff(working: [1 => [['08:00', '11:00'], ['12:00', '16:00']]]);

    expect(localRanges(DayAvailability::free($shop, $staff, '2027-01-11', online: true)))->toBe(['09:00-11:00', '12:00-13:00', '15:00-16:00'])
        ->and(localRanges(DayAvailability::free($shop, $staff, '2027-01-11', online: false)))->toBe(['08:00-11:00', '12:00-16:00']);
});

it('treats a day without working hours as a day off when the member has some rows', function () {
    $staff = F::staff(working: [2 => [['09:00', '18:00']]]);

    expect(DayAvailability::free(F::shop(), $staff, '2027-01-11', online: true)->isEmpty())->toBeTrue()
        ->and(DayAvailability::free(F::shop(), $staff, '2027-01-12', online: true)->isEmpty())->toBeFalse();
});

it('has no availability on closures: single day, range and overlapping holiday', function () {
    $shop = F::shop(closures: [
        ['2027-01-11', '2027-01-11'],
        ['2027-01-20', '2027-01-25'],
        ['2027-01-25', '2027-01-25'], // a holiday inside the range
    ]);

    foreach (['2027-01-11', '2027-01-20', '2027-01-22', '2027-01-25'] as $closed) {
        expect(DayAvailability::free($shop, F::staff(), $closed, online: true)->isEmpty())->toBeTrue()
            ->and(DayAvailability::free($shop, F::staff(), $closed, online: false)->isEmpty())->toBeTrue();
    }

    foreach (['2027-01-12', '2027-01-19', '2027-01-26'] as $open) {
        expect(DayAvailability::free($shop, F::staff(), $open, online: true)->isEmpty())->toBeFalse();
    }
});

it('subtracts time off partially overlapping a window', function () {
    $staff = F::staff(timeOff: [
        ['2027-01-11 06:00', '2027-01-11 09:30'], // until 10:30 local
        ['2027-01-11 12:00', '2027-01-11 12:15'], // 13:00-13:15 local
    ]);

    expect(localRanges(DayAvailability::free(F::shop(), $staff, '2027-01-11', online: true)))->toBe(['10:30-13:00', '13:15-18:00']);
});

it('subtracts the blocked intervals of active appointments', function () {
    $staff = F::staff(appointments: [['2027-01-11 09:00', '2027-01-11 09:45'], ['2027-01-11 16:30', '2027-01-11 17:30']]);

    expect(localRanges(DayAvailability::free(F::shop(), $staff, '2027-01-11', online: true)))->toBe(['09:00-10:00', '10:45-17:30']);
});

it('converts a spring-forward window to its real length (2027-03-28: 01:00-04:00 is 2 hours)', function () {
    $shop = F::shop([7 => [['01:00', '04:00']]]);
    $free = DayAvailability::free($shop, F::staff(), '2027-03-28', online: true);

    expect($free->intervals())->toHaveCount(1)
        ->and((string) $free->intervals()[0])->toBe('[2027-03-28 00:00:00, 2027-03-28 02:00:00)')
        ->and($free->intervals()[0]->lengthInMinutes())->toBe(120);
});

it('converts a fall-back window to its real length (2027-10-31: 01:00-04:00 is 4 hours)', function () {
    $shop = F::shop([7 => [['01:00', '04:00']]]);
    $free = DayAvailability::free($shop, F::staff(), '2027-10-31', online: true);

    expect((string) $free->intervals()[0])->toBe('[2027-10-30 23:00:00, 2027-10-31 03:00:00)')
        ->and($free->intervals()[0]->lengthInMinutes())->toBe(240);
});

it('uses summer time after the change', function () {
    $free = DayAvailability::free(F::shop(), F::staff(), '2027-03-29', online: true);

    expect((string) $free->intervals()[0])->toBe('[2027-03-29 07:00:00, 2027-03-29 16:00:00)');
});

it('removes only the range of a time-range closure, on every day of its dates, online and manual', function () {
    $shop = F::shop(partialClosures: [['2027-01-11', '2027-01-12', '12:00', '15:30']]);

    foreach (['2027-01-11', '2027-01-12'] as $date) {
        expect(localRanges(DayAvailability::free($shop, F::staff(), $date, online: true)))->toBe(['09:00-12:00', '15:30-18:00'])
            ->and(localRanges(DayAvailability::free($shop, F::staff(), $date, online: false)))->toBe(['09:00-12:00', '15:30-18:00']);
    }

    expect(localRanges(DayAvailability::free($shop, F::staff(), '2027-01-13', online: true)))->toBe(['09:00-18:00']);
});

it('applies a time-range closure on local wall-clock time across DST changes', function () {
    // 28/03/2027 spring forward (CET → CEST), 31/10/2027 fall back: always 14:00–16:00 local.
    $shop = F::shop(partialClosures: [['2027-03-27', '2027-03-29', '14:00', '16:00'], ['2027-10-30', '2027-11-01', '14:00', '16:00']]);

    foreach (['2027-03-27', '2027-03-28', '2027-03-29', '2027-10-30', '2027-10-31', '2027-11-01'] as $date) {
        expect(localRanges(DayAvailability::free($shop, F::staff(), $date, online: true)))->toBe(['09:00-14:00', '16:00-18:00']);
    }

    // Summer: 14:00 local = 12:00 UTC; winter: 13:00 UTC.
    expect($shop->closedWindows('2027-03-29')->intervals()[0]->start->format('H:i'))->toBe('12:00')
        ->and($shop->closedWindows('2027-03-27')->intervals()[0]->start->format('H:i'))->toBe('13:00');
});
