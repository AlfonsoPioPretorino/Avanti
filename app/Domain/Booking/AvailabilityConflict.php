<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Why a concrete time does not fit the availability rules (docs/04-BOOKING-ENGINE.md §2–§4).
 * Manual bookings may override every conflict except Overlap (which needs an explicit double-booking
 * confirmation) — see App\Actions\Booking\CreateAppointment.
 */
enum AvailabilityConflict: string
{
    case Past = 'past';
    case LeadTime = 'lead_time';
    case BeyondHorizon = 'beyond_horizon';
    case Closure = 'closure';
    case OutsideOpeningHours = 'outside_opening_hours';
    case OutsideWorkingHours = 'outside_working_hours';
    case TimeOff = 'time_off';
    case Overlap = 'overlap';
    case SpansMidnight = 'spans_midnight';

    public function label(): string
    {
        return __('booking.conflicts.'.$this->value);
    }
}
