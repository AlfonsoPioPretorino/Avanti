<?php

declare(strict_types=1);

use App\Domain\Booking\Interval;
use App\Domain\Booking\IntervalSet;
use Tests\Support\BookingFixtures as F;

/**
 * @return list<string>
 */
function intervalPairs(IntervalSet $set): array
{
    return array_map(fn (Interval $i): string => $i->start->format('H:i').'-'.$i->end->format('H:i'), $set->intervals());
}

it('treats intervals as half-open', function () {
    $a = F::interval('2027-01-11 09:00', '2027-01-11 10:00');
    $b = F::interval('2027-01-11 10:00', '2027-01-11 11:00');

    expect($a->overlaps($b))->toBeFalse()
        ->and($a->containsInstant(F::utc('2027-01-11 09:00')))->toBeTrue()
        ->and($a->containsInstant(F::utc('2027-01-11 10:00')))->toBeFalse()
        ->and($a->lengthInMinutes())->toBe(60)
        ->and($a->intersect($b))->toBeNull();
});

it('rejects an end before the start and ignores empty intervals', function () {
    expect(fn () => F::interval('2027-01-11 10:00', '2027-01-11 09:00'))->toThrow(InvalidArgumentException::class);

    $empty = F::interval('2027-01-11 10:00', '2027-01-11 10:00');
    expect($empty->isEmpty())->toBeTrue()
        ->and(IntervalSet::of($empty)->isEmpty())->toBeTrue()
        ->and($empty->overlaps(F::interval('2027-01-11 09:00', '2027-01-11 11:00')))->toBeFalse();
});

it('normalises: sorts, merges overlapping and touching intervals', function () {
    $set = F::set([
        ['2027-01-11 14:00', '2027-01-11 15:00'],
        ['2027-01-11 09:00', '2027-01-11 10:00'],
        ['2027-01-11 10:00', '2027-01-11 11:00'],
        ['2027-01-11 10:30', '2027-01-11 10:45'],
        ['2027-01-11 14:30', '2027-01-11 16:00'],
    ]);

    expect(intervalPairs($set))->toBe(['09:00-11:00', '14:00-16:00']);
});

it('computes unions', function () {
    $a = F::set([['2027-01-11 09:00', '2027-01-11 10:00']]);
    $b = F::set([['2027-01-11 09:30', '2027-01-11 11:00'], ['2027-01-11 12:00', '2027-01-11 13:00']]);

    expect(intervalPairs($a->union($b)))->toBe(['09:00-11:00', '12:00-13:00']);
});

it('computes intersections', function () {
    $opening = F::set([['2027-01-11 08:00', '2027-01-11 12:00'], ['2027-01-11 14:00', '2027-01-11 18:00']]);
    $working = F::set([['2027-01-11 07:00', '2027-01-11 09:00'], ['2027-01-11 10:00', '2027-01-11 15:00']]);

    expect(intervalPairs($opening->intersect($working)))->toBe(['08:00-09:00', '10:00-12:00', '14:00-15:00'])
        ->and($opening->intersect(IntervalSet::empty())->isEmpty())->toBeTrue();
});

it('subtracts intervals', function () {
    $window = F::set([['2027-01-11 08:00', '2027-01-11 12:00'], ['2027-01-11 13:00', '2027-01-11 17:00']]);
    $busy = F::set([
        ['2027-01-11 07:00', '2027-01-11 08:30'],   // cuts the start
        ['2027-01-11 09:00', '2027-01-11 09:30'],   // hole
        ['2027-01-11 11:30', '2027-01-11 13:30'],   // spans the break
        ['2027-01-11 17:00', '2027-01-11 18:00'],   // touches the end only
    ]);

    expect(intervalPairs($window->subtract($busy)))->toBe(['08:30-09:00', '09:30-11:30', '13:30-17:00'])
        ->and($window->subtract($window)->isEmpty())->toBeTrue()
        ->and($window->subtract(IntervalSet::empty())->equals($window))->toBeTrue();
});

it('checks containment inside a single interval and overlap', function () {
    $set = F::set([['2027-01-11 09:00', '2027-01-11 10:00'], ['2027-01-11 11:00', '2027-01-11 12:00']]);

    expect($set->contains(F::interval('2027-01-11 09:00', '2027-01-11 10:00')))->toBeTrue()
        ->and($set->contains(F::interval('2027-01-11 09:30', '2027-01-11 10:01')))->toBeFalse()
        ->and($set->contains(F::interval('2027-01-11 09:30', '2027-01-11 11:30')))->toBeFalse()
        ->and($set->contains(F::interval('2027-01-11 11:15', '2027-01-11 11:45')))->toBeTrue()
        ->and($set->overlaps(F::interval('2027-01-11 10:00', '2027-01-11 11:00')))->toBeFalse()
        ->and($set->overlaps(F::interval('2027-01-11 10:59', '2027-01-11 11:01')))->toBeTrue();
});

it('is immutable', function () {
    $a = F::set([['2027-01-11 09:00', '2027-01-11 10:00']]);
    $a->union(F::set([['2027-01-11 11:00', '2027-01-11 12:00']]));
    $a->subtract($a);

    expect(intervalPairs($a))->toBe(['09:00-10:00']);
});
