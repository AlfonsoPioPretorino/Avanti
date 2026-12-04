<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Hours\EffectiveSchedule;

/**
 * Availability of one staff member on one shop-local day (docs/04-BOOKING-ENGINE.md §2). Pure.
 *
 * 1. closure → nothing (a time-range closure removes only its range); 2. effective working hours (own rows, or the opening hours when the member
 * has none); 3. online only: ∩ opening hours; 4. converted to UTC DST-safely; 5. minus time off;
 * 6. minus the blocked intervals of active appointments. Result: free half-open UTC intervals.
 */
final class DayAvailability
{
    private function __construct() {}

    /** Effective working hours of the day in UTC (closures and opening hours NOT applied). */
    public static function workingWindows(ShopCalendar $shop, StaffCalendar $staff, string $date): IntervalSet
    {
        $schedule = EffectiveSchedule::resolve($staff->workingHours, $shop->openingHours);

        return $shop->localRanges($date, $schedule->forDay(ShopCalendar::isoDay($date)));
    }

    /** Steps 1–4: when the member can be booked at all that day. */
    public static function windows(ShopCalendar $shop, StaffCalendar $staff, string $date, bool $online): IntervalSet
    {
        if ($shop->isClosedOn($date)) {
            return IntervalSet::empty();
        }

        $windows = self::workingWindows($shop, $staff, $date)->subtract($shop->closedWindows($date));

        return $online ? $windows->intersect($shop->openingWindows($date)) : $windows;
    }

    /** Steps 1–7: free UTC intervals. */
    public static function free(ShopCalendar $shop, StaffCalendar $staff, string $date, bool $online): IntervalSet
    {
        return self::windows($shop, $staff, $date, $online)
            ->subtract($staff->timeOff)
            ->subtract($staff->busy);
    }
}
