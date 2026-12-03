<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Domain\Hours\LocalDateTime;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The shop calendar runs FullCalendar in a "floating" UTC mode: every date it shows or sends back is
 * a shop-local wall-clock string ("2027-03-28T10:30:00") with no offset, so the browser timezone never
 * matters and no timezone plugin is needed. This class is the only place that converts between those
 * strings and UTC instants:
 *
 * - UTC → wall clock: plain conversion to the shop timezone.
 * - wall clock → UTC: LocalDateTime::toUtc (DST-safe: non-existent times move forward by the gap,
 *   ambiguous times use the first, summer-time occurrence).
 *
 * Durations are always computed between real UTC instants, never between wall-clock strings.
 */
final class WallClock
{
    /** Longest range the calendar may request at once (a month view plus the surrounding weeks). */
    public const int MAX_RANGE_DAYS = 62;

    private function __construct() {}

    /** "2027-03-28T10:30:00" in the shop timezone. */
    public static function format(CarbonImmutable $instant, string $timezone): string
    {
        return $instant->setTimezone($timezone)->format('Y-m-d\TH:i:s');
    }

    /**
     * Wall-clock "Y-m-d\TH:i" (seconds, if any, must be 00) in the shop timezone → UTC instant.
     *
     * @throws InvalidArgumentException
     */
    public static function toUtc(string $wallClock, string $timezone): CarbonImmutable
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(?::00(?:\.000)?)?$/', $wallClock, $m) !== 1) {
            throw new InvalidArgumentException("Invalid wall-clock time [{$wallClock}].");
        }

        return LocalDateTime::toUtc($m[1], $m[2], $timezone);
    }

    /**
     * Local dates [$from, $to) ("Y-m-d", end exclusive, as FullCalendar sends them) → UTC instants of
     * the first local midnight and of the local midnight that ends the range.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     *
     * @throws InvalidArgumentException
     */
    public static function dayRange(string $from, string $to, string $timezone): array
    {
        $start = LocalDateTime::startOfDayUtc($from, $timezone);
        $end = LocalDateTime::startOfDayUtc($to, $timezone);

        if ($end->lessThanOrEqualTo($start)) {
            throw new InvalidArgumentException("Empty date range [{$from}, {$to}).");
        }

        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > self::MAX_RANGE_DAYS) {
            throw new InvalidArgumentException("Date range [{$from}, {$to}) is too long.");
        }

        return [$start, $end];
    }
}
