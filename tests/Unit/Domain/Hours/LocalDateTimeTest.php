<?php

declare(strict_types=1);

use App\Domain\Hours\LocalDateTime;

it('converts shop-local wall-clock time to UTC', function (string $date, string $time, string $utc) {
    expect(LocalDateTime::toUtc($date, $time, 'Europe/Rome')->toIso8601String())->toBe($utc);
})->with([
    'winter (CET, +1)' => ['2027-01-12', '10:30', '2027-01-12T09:30:00+00:00'],
    'summer (CEST, +2)' => ['2027-07-12', '10:30', '2027-07-12T08:30:00+00:00'],
    'local midnight' => ['2027-01-01', '00:00', '2026-12-31T23:00:00+00:00'],
    'spring forward, before the gap' => ['2027-03-28', '01:00', '2027-03-28T00:00:00+00:00'],
    'spring forward, after the gap' => ['2027-03-28', '04:00', '2027-03-28T02:00:00+00:00'],
    // 02:00–02:59 does not exist on 2027-03-28: moved forward by the gap (02:30 -> 03:30 CEST).
    'spring forward, non-existent time' => ['2027-03-28', '02:30', '2027-03-28T01:30:00+00:00'],
    // 02:00–02:59 happens twice on 2027-10-31: the earlier (CEST) instant is used.
    'fall back, ambiguous time' => ['2027-10-31', '02:30', '2027-10-31T00:30:00+00:00'],
    'fall back, after' => ['2027-10-31', '03:00', '2027-10-31T02:00:00+00:00'],
]);

it('keeps the result in UTC', function () {
    expect(LocalDateTime::toUtc('2027-05-01', '09:00', 'Europe/Rome')->getTimezone()->getName())->toBeIn(['UTC', '+00:00']);
});

it('rejects invalid dates and times', function (string $date, string $time) {
    LocalDateTime::toUtc($date, $time, 'Europe/Rome');
})->with([
    ['2027-02-30', '10:00'],
    ['2027-13-01', '10:00'],
    ['12/01/2027', '10:00'],
    ['2027-01-12', '24:00'],
    ['2027-01-12', '9:00'],
])->throws(InvalidArgumentException::class);

it('gives the start of a local day in UTC', function () {
    expect(LocalDateTime::startOfDayUtc('2027-07-01', 'Europe/Rome')->toIso8601String())->toBe('2027-06-30T22:00:00+00:00');
});
