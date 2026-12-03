<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Models\Appointment;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Move (and, for the shop, resize / reassign) an active appointment: same algorithm as creation,
 * excluding the appointment itself from the busy intervals. Writes a history row with old/new start.
 * CONTRACT — implemented in Phase 3 wave 1 (booking-engine agent). Signature is fixed.
 */
final class RescheduleAppointment
{
    /**
     * @param  ShopMember|null  $member  null = keep the current member
     * @param  int|null  $durationMinutes  shop only (calendar resize); null = keep
     * @param  bool  $byCustomer  enforces the cancellation notice and online rules
     *
     * @throws SlotNoLongerAvailable
     * @throws BookingRuleViolation
     */
    public function handle(
        Appointment $appointment,
        CarbonImmutable $startsAt,
        ?ShopMember $member,
        ?User $actor,
        bool $byCustomer = false,
        ?int $durationMinutes = null,
        bool $overrideAvailability = false,
        bool $allowDoubleBooking = false,
    ): Appointment {
        throw new LogicException('Not implemented yet.');
    }
}
