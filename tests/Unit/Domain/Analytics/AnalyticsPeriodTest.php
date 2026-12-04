<?php

declare(strict_types=1);

use App\Domain\Analytics\AnalyticsPeriod;
use Carbon\CarbonImmutable;

const ANALYTICS_TEST_TZ = 'Europe/Rome';

it('builds "last N days" presets ending today (shop-local), today included', function (string $preset, string $from) {
    // 23:30 UTC on 14/04 is already 15/04 in Rome (CEST).
    $period = AnalyticsPeriod::preset($preset, ANALYTICS_TEST_TZ, CarbonImmutable::parse('2027-04-14 23:30', 'UTC'));

    expect($period->from)->toBe($from)
        ->and($period->to)->toBe('2027-04-15')
        ->and($period->days())->toBe((int) $preset);
})->with([
    '30 days' => ['30', '2027-03-17'],
    '90 days' => ['90', '2027-01-16'],
    '365 days' => ['365', '2026-04-16'],
]);

it('converts the local days to a half-open UTC range across the DST change', function () {
    // March 2027 starts in CET (UTC+1) and ends in CEST (UTC+2).
    $period = AnalyticsPeriod::custom('2027-03-01', '2027-03-31', ANALYTICS_TEST_TZ, CarbonImmutable::parse('2027-04-15 10:00', 'UTC'));

    expect($period->utcStart()->format('Y-m-d H:i'))->toBe('2027-02-28 23:00')
        ->and($period->utcEnd()->format('Y-m-d H:i'))->toBe('2027-03-31 22:00')
        ->and($period->days())->toBe(31)
        ->and($period->fromDate()->format('d/m/Y H:i e'))->toBe('01/03/2027 00:00 Europe/Rome')
        ->and($period->toDate()->format('d/m/Y'))->toBe('31/03/2027');
});

it('accepts a one-day period and a period ending today', function () {
    $period = AnalyticsPeriod::custom('2027-04-15', '2027-04-15', ANALYTICS_TEST_TZ, CarbonImmutable::parse('2027-04-15 10:00', 'UTC'));

    expect($period->days())->toBe(1)
        ->and($period->utcStart()->format('Y-m-d H:i'))->toBe('2027-04-14 22:00')
        ->and($period->utcEnd()->format('Y-m-d H:i'))->toBe('2027-04-15 22:00');
});

it('rejects invalid custom periods with a reason', function (string $from, string $to, string $reason) {
    expect(fn () => AnalyticsPeriod::custom($from, $to, ANALYTICS_TEST_TZ, CarbonImmutable::parse('2027-04-15 10:00', 'UTC')))
        ->toThrow(InvalidArgumentException::class, $reason);
})->with([
    'not a date' => ['ieri', '2027-04-01', 'invalid'],
    'overflowing date' => ['2027-02-30', '2027-03-01', 'invalid'],
    'empty' => ['', '', 'invalid'],
    'reversed' => ['2027-04-10', '2027-04-01', 'order'],
    'ends tomorrow' => ['2027-04-01', '2027-04-16', 'future'],
    'longer than 366 days' => ['2026-04-13', '2027-04-14', 'too_long'],
]);

it('allows exactly 366 days', function () {
    expect(AnalyticsPeriod::custom('2026-04-15', '2027-04-15', ANALYTICS_TEST_TZ, CarbonImmutable::parse('2027-04-15 10:00', 'UTC'))->days())->toBe(366);
});

it('rejects unknown presets', function () {
    AnalyticsPeriod::preset('7', ANALYTICS_TEST_TZ);
})->throws(InvalidArgumentException::class);
