<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Domain\Booking\BookingRuleViolation;
use App\Models\Appointment;
use App\Models\User;
use LogicException;

/**
 * Cancel an active appointment, by the customer (notice period enforced) or by the shop.
 * Frees the slot immediately. CONTRACT — implemented in Phase 3 wave 1. Signature is fixed.
 */
final class CancelAppointment
{
    /**
     * @throws BookingRuleViolation
     */
    public function handle(Appointment $appointment, ?User $actor, bool $byCustomer, ?string $reason = null): Appointment
    {
        throw new LogicException('Not implemented yet.');
    }
}
