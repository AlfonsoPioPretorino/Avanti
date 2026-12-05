<?php

declare(strict_types=1);

namespace App\Domain\Ratings;

use Carbon\CarbonImmutable;

/**
 * When a visit can be rated (docs/09-RATINGS.md §2): until the END of the 60th local day after the day of
 * the visit, in the shop's timezone. A visit on 12/11 (Rome) can be rated through 11/01 23:59:59 Rome,
 * whatever the DST changes in between. Pure: no clock, no database.
 */
final class RatingWindow
{
    private function __construct() {}

    /** First instant (UTC) at which the visit can no longer be rated. */
    public static function closesAt(CarbonImmutable $visitStart, string $timezone): CarbonImmutable
    {
        return $visitStart->setTimezone($timezone)
            ->startOfDay()
            ->addDays(RatingRules::WINDOW_DAYS + 1)
            ->utc();
    }

    public static function isOpen(CarbonImmutable $visitStart, string $timezone, CarbonImmutable $now): bool
    {
        return $now->lessThan(self::closesAt($visitStart, $timezone));
    }

    /** Last local day on which the visit can still be rated (for "Puoi valutare fino al …"). */
    public static function lastDay(CarbonImmutable $visitStart, string $timezone): CarbonImmutable
    {
        return $visitStart->setTimezone($timezone)->startOfDay()->addDays(RatingRules::WINDOW_DAYS);
    }
}
