<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Domain\Booking\BookingRuleViolation;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use LogicException;

/**
 * Confirm / complete / no-show / no-show → completed (docs/04-BOOKING-ENGINE.md §6). Cancellations
 * go through CancelAppointment. Maintains customers.no_show_count.
 * CONTRACT — implemented in Phase 3 wave 1. Signature is fixed.
 */
final class ChangeAppointmentStatus
{
    /**
     * @throws BookingRuleViolation
     */
    public function handle(Appointment $appointment, AppointmentStatus $to, ?User $actor, ?string $reason = null): Appointment
    {
        throw new LogicException('Not implemented yet.');
    }
}
