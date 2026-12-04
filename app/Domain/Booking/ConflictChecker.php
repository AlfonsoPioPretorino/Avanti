<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use Carbon\CarbonImmutable;

/**
 * Which availability rules a concrete booking breaks for one member (pure; the data comes from
 * AvailabilityLoader). Mirrors SlotFinder: a slot it offers yields no conflict here.
 *
 * - `$serviceStart` drives Past / LeadTime / BeyondHorizon (like the slot finder); `$blocked`
 *   (buffers included) drives hours, time off and overlap.
 * - Past wins over LeadTime (a past time is not also reported as "too close").
 * - Hours checks ignore closures (reported separately as Closure, also when the booking only touches a
 *   time-range closure) and use the local day of the
 *   blocked start; a blocked interval crossing local midnight is SpansMidnight.
 */
final class ConflictChecker
{
    /**
     * @return list<AvailabilityConflict>
     */
    public function check(
        ShopCalendar $shop,
        StaffCalendar $staff,
        Interval $blocked,
        CarbonImmutable $serviceStart,
        bool $online,
        CarbonImmutable $now,
    ): array {
        $found = [];
        $date = $shop->localDate($blocked->start);
        $lastDate = $blocked->isEmpty() ? $date : $shop->localDate($blocked->end->subSecond());

        if ($lastDate !== $date) {
            $found[] = AvailabilityConflict::SpansMidnight;
        }

        if ($serviceStart->lessThan($now)) {
            $found[] = AvailabilityConflict::Past;
        } elseif ($online && $serviceStart->lessThan($shop->earliestOnlineStart($now))) {
            $found[] = AvailabilityConflict::LeadTime;
        }

        if ($online && $shop->localDate($serviceStart) > $shop->lastBookableDate($now)) {
            $found[] = AvailabilityConflict::BeyondHorizon;
        }

        for ($day = $date; $day <= $lastDate; $day = ShopCalendar::addDays($day, 1)) {
            if ($shop->isClosedOn($day) || $shop->closedWindows($day)->overlaps($blocked)) {
                $found[] = AvailabilityConflict::Closure;

                break;
            }
        }

        if ($online && ! $shop->openingWindows($date)->contains($blocked)) {
            $found[] = AvailabilityConflict::OutsideOpeningHours;
        }

        if (! DayAvailability::workingWindows($shop, $staff, $date)->contains($blocked)) {
            $found[] = AvailabilityConflict::OutsideWorkingHours;
        }

        if ($staff->timeOff->overlaps($blocked)) {
            $found[] = AvailabilityConflict::TimeOff;
        }

        if ($staff->busy->overlaps($blocked)) {
            $found[] = AvailabilityConflict::Overlap;
        }

        return array_values(array_filter(
            AvailabilityConflict::cases(),
            fn (AvailabilityConflict $conflict): bool => in_array($conflict, $found, true),
        ));
    }
}
