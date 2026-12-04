<?php

declare(strict_types=1);

use App\Domain\Analytics\TimeBuckets;

it('buckets UTC hours by local weekday and hour with the offset valid at each instant', function () {
    $buckets = TimeBuckets::fromUtcHours([
        '2027-01-12 08' => 2, // Tuesday 09:00 CET (UTC+1)
        '2027-07-13 07' => 3, // Tuesday 09:00 CEST (UTC+2)
        '2027-01-10 23' => 1, // Sunday 23:00 UTC = Monday 00:00 CET: next local day
    ], 'Europe/Rome');

    expect($buckets['weekdays'])->toBe([1 => 1, 2 => 5, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0])
        ->and($buckets['hours'][9])->toBe(5)
        ->and($buckets['hours'][0])->toBe(1)
        ->and(array_sum($buckets['hours']))->toBe(6)
        ->and(array_keys($buckets['hours']))->toBe(range(0, 23));
});

it('keeps the same local hour on both sides of the spring-forward change', function () {
    // Saturday 27/03/2027 10:00 CET and Monday 29/03/2027 10:00 CEST (clocks moved on Sunday 28/03 at 02:00).
    $buckets = TimeBuckets::fromUtcHours([
        '2027-03-27 09' => 1,
        '2027-03-28 00' => 1, // Sunday 01:00 CET, the last hour before the jump
        '2027-03-28 01' => 1, // Sunday 03:00 CEST: local 02:00 does not exist
        '2027-03-29 08' => 1,
    ], 'Europe/Rome');

    expect($buckets['hours'][10])->toBe(2)
        ->and($buckets['hours'][1])->toBe(1)
        ->and($buckets['hours'][2])->toBe(0)
        ->and($buckets['hours'][3])->toBe(1)
        ->and($buckets['weekdays'][6])->toBe(1)
        ->and($buckets['weekdays'][7])->toBe(2)
        ->and($buckets['weekdays'][1])->toBe(1);
});

it('puts both UTC hours of the repeated autumn hour in local 02', function () {
    // Sunday 31/10/2027: 02:00–03:00 happens twice (CEST, then CET).
    $buckets = TimeBuckets::fromUtcHours([
        '2027-10-31 00' => 1, // 02:xx CEST
        '2027-10-31 01' => 2, // 02:xx CET
        '2027-10-31 02' => 4, // 03:xx CET
        '2027-10-30 22' => 8, // Sunday 00:xx CEST (Saturday in UTC)
    ], 'Europe/Rome');

    expect($buckets['hours'][2])->toBe(3)
        ->and($buckets['hours'][3])->toBe(4)
        ->and($buckets['hours'][0])->toBe(8)
        ->and($buckets['weekdays'][7])->toBe(15)
        ->and($buckets['weekdays'][6])->toBe(0);
});

it('returns empty buckets for no data', function () {
    $buckets = TimeBuckets::fromUtcHours([], 'Europe/Rome');

    expect(array_sum($buckets['weekdays']))->toBe(0)
        ->and(array_sum($buckets['hours']))->toBe(0)
        ->and($buckets['weekdays'])->toHaveCount(7)
        ->and($buckets['hours'])->toHaveCount(24);
});

it('rejects malformed buckets', function () {
    TimeBuckets::fromUtcHours(['2027-13-45 99' => 1], 'Europe/Rome');
})->throws(InvalidArgumentException::class);
