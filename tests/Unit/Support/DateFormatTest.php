<?php

declare(strict_types=1);

use App\Support\DateFormat;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;

beforeEach(function (): void {
    App::setLocale('it');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('formats date, time and datetime in the shop timezone (winter, UTC+1)', function (): void {
    $at = CarbonImmutable::parse('2027-01-12 09:30:00', 'UTC');

    expect(DateFormat::date($at))->toBe('12/01/2027')
        ->and(DateFormat::time($at))->toBe('10:30')
        ->and(DateFormat::dateTime($at))->toBe('12/01/2027 10:30');
});

it('formats in summer time (UTC+2)', function (): void {
    $at = CarbonImmutable::parse('2027-07-01 08:05:00', 'UTC');

    expect(DateFormat::dateTime($at))->toBe('01/07/2027 10:05');
});

it('uses 24h time', function (): void {
    expect(DateFormat::time(CarbonImmutable::parse('2027-01-12 14:45:00', 'UTC')))->toBe('15:45');
});

it('handles the spring-forward DST change', function (string $utc, string $local): void {
    expect(DateFormat::dateTime(CarbonImmutable::parse($utc, 'UTC')))->toBe($local);
})->with([
    'just before' => ['2027-03-28 00:59:00', '28/03/2027 01:59'],
    'at the switch' => ['2027-03-28 01:00:00', '28/03/2027 03:00'],
    'after the switch' => ['2027-03-28 01:30:00', '28/03/2027 03:30'],
]);

it('handles the fall-back DST change (02:30 local occurs twice)', function (string $utc, string $local): void {
    expect(DateFormat::dateTime(CarbonImmutable::parse($utc, 'UTC')))->toBe($local);
})->with([
    'first 02:30 (CEST)' => ['2027-10-31 00:30:00', '31/10/2027 02:30'],
    'second 02:30 (CET)' => ['2027-10-31 01:30:00', '31/10/2027 02:30'],
    'after' => ['2027-10-31 02:30:00', '31/10/2027 03:30'],
]);

it('crosses to the next local day when UTC is before midnight', function (): void {
    $at = CarbonImmutable::parse('2027-01-12 23:30:00', 'UTC');

    expect(DateFormat::date($at))->toBe('13/01/2027')
        ->and(DateFormat::time($at))->toBe('00:30')
        ->and(DateFormat::weekdayShort($at))->toBe('mer');
});

it('supports other target timezones', function (): void {
    $at = CarbonImmutable::parse('2027-01-12 09:30:00', 'UTC');

    expect(DateFormat::dateTime($at, 'UTC'))->toBe('12/01/2027 09:30')
        ->and(DateFormat::dateTime($at, 'America/New_York'))->toBe('12/01/2027 04:30');
});

it('does not mutate the input', function (): void {
    Carbon::setTestNow('2027-01-12 23:30:00');
    $mutable = Carbon::now('UTC');
    $before = $mutable->toIso8601String();

    DateFormat::dateTime($mutable);
    DateFormat::longDate($mutable);
    DateFormat::weekdayDayMonth($mutable);

    expect($mutable->toIso8601String())->toBe($before)
        ->and($mutable->getTimezone()->getName())->toBe('UTC')
        ->and($mutable->locale)->toBe(Carbon::getLocale());
});

it('formats long Italian forms', function (): void {
    $at = CarbonImmutable::parse('2027-01-12 09:30:00', 'UTC');

    expect(DateFormat::weekdayDayMonth($at))->toBe('martedì 12/01')
        ->and(DateFormat::longDate($at))->toBe('martedì 12 gennaio 2027');
});

it('uses the local day for long forms near midnight', function (): void {
    $at = CarbonImmutable::parse('2027-01-11 23:15:00', 'UTC');

    expect(DateFormat::longDate($at))->toBe('martedì 12 gennaio 2027');
});

it('returns short weekday names starting on Monday', function (): void {
    expect(DateFormat::weekdaysShort())->toBe([
        1 => 'lun',
        2 => 'mar',
        3 => 'mer',
        4 => 'gio',
        5 => 'ven',
        6 => 'sab',
        7 => 'dom',
    ]);
});
