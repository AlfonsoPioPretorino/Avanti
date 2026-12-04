<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Turns appointment counts per UTC hour ("2027-03-28 09" => 4, as grouped by MySQL on `starts_at`) into
 * counts per local weekday (1 = Monday … 7 = Sunday) and per local hour (0–23) in the shop timezone.
 *
 * Grouping by UTC hour in SQL keeps the result small (at most 24 rows per day of the period) and needs no
 * MySQL timezone tables (CONVERT_TZ); each bucket is converted here with PHP's tz database, so every bucket
 * gets the offset valid at that instant: CET (+1) in winter, CEST (+2) in summer, both sides of a DST change.
 * Exact as long as the timezone's offsets are whole hours (true for Europe/Rome and every Italian shop).
 * On the autumn night the local hour 02 happens twice: both UTC hours land in local hour 2.
 */
final class TimeBuckets
{
    private function __construct() {}

    /**
     * @param  iterable<string, int>  $countsByUtcHour  "Y-m-d H" (UTC) => count
     * @return array{weekdays: array<int, int>, hours: array<int, int>}
     */
    public static function fromUtcHours(iterable $countsByUtcHour, string $timezone): array
    {
        $weekdays = array_fill(1, 7, 0);
        $hours = array_fill(0, 24, 0);

        foreach ($countsByUtcHour as $utcHour => $count) {
            $instant = CarbonImmutable::createFromFormat('!Y-m-d H', (string) $utcHour, 'UTC');

            if (! $instant instanceof CarbonImmutable || $instant->format('Y-m-d H') !== (string) $utcHour) {
                throw new InvalidArgumentException("Invalid UTC hour bucket [{$utcHour}].");
            }

            $local = $instant->setTimezone($timezone);
            $weekdays[$local->isoWeekday()] += $count;
            $hours[$local->hour] += $count;
        }

        return ['weekdays' => $weekdays, 'hours' => $hours];
    }
}
