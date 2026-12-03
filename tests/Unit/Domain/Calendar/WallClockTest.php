<?php

declare(strict_types=1);

use App\Domain\Calendar\WallClock;
use Carbon\CarbonImmutable;

it('formats UTC instants as shop-local wall-clock strings', function (string $utc, string $wallClock) {
    expect(WallClock::format(CarbonImmutable::parse($utc, 'UTC'), 'Europe/Rome'))->toBe($wallClock);
})->with([
    'winter (CET)' => ['2027-01-12 09:30:00', '2027-01-12T10:30:00'],
    'summer (CEST)' => ['2027-07-12 08:30:00', '2027-07-12T10:30:00'],
    'local day differs from UTC day' => ['2026-12-31 23:30:00', '2027-01-01T00:30:00'],
    'spring forward: last CET minute' => ['2027-03-28 00:59:00', '2027-03-28T01:59:00'],
    'spring forward: first CEST minute' => ['2027-03-28 01:00:00', '2027-03-28T03:00:00'],
    // 02:30 happens twice on 2027-10-31: both instants show the same wall-clock time.
    'fall back: first 02:30 (CEST)' => ['2027-10-31 00:30:00', '2027-10-31T02:30:00'],
    'fall back: second 02:30 (CET)' => ['2027-10-31 01:30:00', '2027-10-31T02:30:00'],
]);

it('converts wall-clock strings back to UTC, DST-safe', function (string $wallClock, string $utc) {
    expect(WallClock::toUtc($wallClock, 'Europe/Rome')->utc()->format('Y-m-d H:i'))->toBe($utc);
})->with([
    'winter' => ['2027-01-12T10:30', '2027-01-12 09:30'],
    'summer with seconds' => ['2027-07-12T10:30:00', '2027-07-12 08:30'],
    'space separator' => ['2027-07-12 10:30', '2027-07-12 08:30'],
    'non-existent time moves forward by the gap' => ['2027-03-28T02:30', '2027-03-28 01:30'],
    'ambiguous time uses the first occurrence' => ['2027-10-31T02:30', '2027-10-31 00:30'],
]);

it('round-trips every quarter hour of both DST days except the non-existent/ambiguous hour', function (string $date) {
    foreach (range(0, 23 * 4 + 3) as $quarter) {
        $wallClock = sprintf('%sT%02d:%02d', $date, intdiv($quarter, 4), ($quarter % 4) * 15);
        if (str_contains($wallClock, 'T02:')) {
            continue;
        }

        expect(WallClock::format(WallClock::toUtc($wallClock, 'Europe/Rome'), 'Europe/Rome'))->toBe($wallClock.':00');
    }
})->with(['2027-03-28', '2027-10-31']);

it('measures durations on real instants across DST changes', function () {
    // 01:30 → 03:30 wall clock on the spring-forward night is only one real hour.
    $start = WallClock::toUtc('2027-03-28T01:30', 'Europe/Rome');
    $end = WallClock::toUtc('2027-03-28T03:30', 'Europe/Rome');

    expect((int) $start->diffInMinutes($end))->toBe(60);
});

it('rejects malformed wall-clock strings', function (string $value) {
    WallClock::toUtc($value, 'Europe/Rome');
})->with([
    '2027-01-12',
    '2027-01-12T10:30:15',
    '2027-01-12T25:00',
    '2027-02-30T10:00',
    '2027-01-12T10:30:00Z',
    '2027-01-12T10:30+01:00',
    'domani',
])->throws(InvalidArgumentException::class);

it('converts a range of local days to UTC midnights, including DST days', function () {
    [$from, $to] = WallClock::dayRange('2027-03-28', '2027-03-29', 'Europe/Rome');

    expect($from->utc()->format('Y-m-d H:i'))->toBe('2027-03-27 23:00')
        ->and($to->utc()->format('Y-m-d H:i'))->toBe('2027-03-28 22:00')
        ->and((int) $from->diffInHours($to))->toBe(23);

    [$from, $to] = WallClock::dayRange('2027-10-31', '2027-11-01', 'Europe/Rome');
    expect((int) $from->diffInHours($to))->toBe(25);
});

it('rejects empty, reversed, invalid or too long ranges', function (string $from, string $to) {
    WallClock::dayRange($from, $to, 'Europe/Rome');
})->with([
    ['2027-01-12', '2027-01-12'],
    ['2027-01-12', '2027-01-05'],
    ['2027-01-12', 'domani'],
    ['2027-01-01', '2027-06-01'],
])->throws(InvalidArgumentException::class);
