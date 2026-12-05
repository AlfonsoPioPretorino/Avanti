<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Domain\Hours\WeeklySchedule;

/**
 * FullCalendar options derived from a weekly schedule (local wall-clock times, see WallClock):
 * `businessHours` (shaded outside) and the visible time window `slotMinTime`/`slotMaxTime`, padded by
 * one hour on each side and defaulting to 07:00–21:00 when there are no hours. The calendar widens the
 * window client-side if an appointment falls outside it (manual bookings may override hours).
 */
final class CalendarHours
{
    private const int DEFAULT_MIN = 7 * 60;

    private const int DEFAULT_MAX = 21 * 60;

    private function __construct() {}

    /**
     * @return array{businessHours: list<array{daysOfWeek: list<int>, startTime: string, endTime: string}>, slotMinTime: string, slotMaxTime: string}
     */
    public static function from(WeeklySchedule $schedule): array
    {
        $businessHours = [];
        $min = null;
        $max = null;

        foreach ($schedule->days() as $isoDay => $ranges) {
            foreach ($ranges as $range) {
                // FullCalendar numbers days 0 = Sunday … 6 = Saturday.
                $businessHours[] = ['daysOfWeek' => [$isoDay % 7], 'startTime' => $range->start(), 'endTime' => $range->end()];
                $min = min($min ?? $range->startMinutes, $range->startMinutes);
                $max = max($max ?? $range->endMinutes, $range->endMinutes);
            }
        }

        return ['businessHours' => $businessHours, ...self::window($min, $max)];
    }

    /**
     * Visible time window around the earliest start and latest end (minutes after midnight), padded by one
     * hour on each side; 07:00–21:00 when there are no hours.
     *
     * @return array{slotMinTime: string, slotMaxTime: string}
     */
    public static function window(?int $min, ?int $max): array
    {
        $min = $min === null ? self::DEFAULT_MIN : max(0, intdiv($min, 60) * 60 - 60);
        $max = $max === null ? self::DEFAULT_MAX : min(24 * 60, (int) ceil($max / 60) * 60 + 60);

        return [
            'slotMinTime' => self::time($min),
            'slotMaxTime' => self::time($max),
        ];
    }

    private static function time(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }
}
