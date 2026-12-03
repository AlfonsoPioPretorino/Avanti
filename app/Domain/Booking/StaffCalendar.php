<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Hours\WeeklySchedule;

/**
 * One shop member as the engine sees it, already loaded (pure, no DB): own weekly working hours
 * (empty = inherits the opening hours, EffectiveSchedule::resolve), time off and active appointments.
 */
final readonly class StaffCalendar
{
    public IntervalSet $busy;

    /**
     * @param  list<BusyAppointment>  $appointments  active appointments (pending/confirmed)
     */
    public function __construct(
        public int $memberId,
        public int $sortOrder,
        public WeeklySchedule $workingHours,
        public IntervalSet $timeOff = new IntervalSet,
        public array $appointments = [],
    ) {
        $this->busy = new IntervalSet(array_map(fn (BusyAppointment $a): Interval => $a->blocked, $appointments));
    }

    /** Number of active appointments starting inside $range (fair assignment for "anyone"). */
    public function appointmentsStartingIn(Interval $range): int
    {
        return count(array_filter($this->appointments, fn (BusyAppointment $a): bool => $range->containsInstant($a->startsAt)));
    }
}
