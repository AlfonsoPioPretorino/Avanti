<?php

declare(strict_types=1);

namespace App\Domain\Hours;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Converts a shop-local wall-clock date + time (as typed by a user) to a UTC instant, DST-safe.
 *
 * DST rules (deterministic, covered by tests):
 * - **Non-existent local time** (spring forward, e.g. 2027-03-28 02:30 Europe/Rome, clocks jump
 *   02:00 → 03:00): moved forward by the gap, i.e. 02:30 → 03:30 CEST (01:30 UTC). This is PHP's
 *   native behaviour and means "the first real instant after the requested wall-clock time".
 * - **Ambiguous local time** (fall back, e.g. 2027-10-31 02:30 Europe/Rome happens twice): the
 *   EARLIER instant is used (summer time, 02:30 CEST = 00:30 UTC), like java.time and RFC 5545.
 *   PHP alone would pick the later one, so this is corrected explicitly.
 *   (Assumes one-hour DST shifts, true for Europe/Rome and every Italian shop.)
 */
final class LocalDateTime
{
    private function __construct() {}

    /**
     * @param  string  $date  "Y-m-d" (local calendar date)
     * @param  string  $time  "H:i" (local wall-clock time)
     */
    public static function toUtc(string $date, string $time, string $timezone): CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            throw new InvalidArgumentException("Invalid local date/time [{$date} {$time}].");
        }

        $local = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$time, $timezone);

        // Overflowing dates such as 2027-02-30 would silently roll over to March.
        if (! $local instanceof CarbonImmutable || $local->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException("Invalid local date [{$date}].");
        }

        $utc = $local->utc();

        // Ambiguous wall-clock time: if one hour earlier shows the same local time, prefer that instant.
        $earlier = $utc->subHour();
        if ($earlier->setTimezone($timezone)->format('Y-m-d H:i') === $date.' '.$time) {
            return $earlier;
        }

        return $utc;
    }

    /**
     * Local midnight of a calendar date, in UTC (start of the local day).
     */
    public static function startOfDayUtc(string $date, string $timezone): CarbonImmutable
    {
        return self::toUtc($date, '00:00', $timezone);
    }
}
