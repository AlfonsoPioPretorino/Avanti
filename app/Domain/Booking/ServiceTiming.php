<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Models\Appointment;
use App\Models\Service;
use Carbon\CarbonImmutable;

/**
 * Duration and buffers of a service, in minutes. Blocked time = buffer_before + duration + buffer_after.
 */
final readonly class ServiceTiming
{
    public function __construct(
        public int $durationMinutes,
        public int $bufferBeforeMinutes = 0,
        public int $bufferAfterMinutes = 0,
    ) {}

    public static function fromService(Service $service): self
    {
        return new self($service->duration_minutes, $service->buffer_before_minutes, $service->buffer_after_minutes);
    }

    /** The timing an existing appointment was booked with (kept when it is moved: docs/04-BOOKING-ENGINE.md). */
    public static function ofAppointment(Appointment $appointment): self
    {
        return new self(
            $appointment->duration_minutes,
            (int) $appointment->blocked_starts_at->diffInMinutes($appointment->starts_at, true),
            (int) $appointment->ends_at->diffInMinutes($appointment->blocked_ends_at, true),
        );
    }

    public function serviceEnd(CarbonImmutable $startsAt): CarbonImmutable
    {
        return $startsAt->utc()->addMinutes($this->durationMinutes);
    }

    /** [start − buffer_before, start + duration + buffer_after) */
    public function blockedFor(CarbonImmutable $startsAt): Interval
    {
        $start = $startsAt->utc();

        return new Interval(
            $start->subMinutes($this->bufferBeforeMinutes),
            $start->addMinutes($this->durationMinutes + $this->bufferAfterMinutes),
        );
    }
}
