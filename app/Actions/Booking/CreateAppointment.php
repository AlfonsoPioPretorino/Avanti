<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Enums\AppointmentSource;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * The ONLY way to create an appointment (online and manual), docs/04-BOOKING-ENGINE.md §4.
 * CONTRACT — implemented in Phase 3 wave 1 (booking-engine agent). Signature is fixed.
 * Authorisation is the caller's job (AppointmentPolicy), incl. `doubleBook` for $allowDoubleBooking.
 */
final class CreateAppointment
{
    /**
     * @param  CarbonImmutable  $startsAt  service start (UTC instant)
     * @param  ShopMember|null  $member  null = "anyone" (online only)
     * @param  bool  $overrideAvailability  manual only: skip hours/closure/time-off/past checks
     * @param  bool  $allowDoubleBooking  manual only: skip the overlap check (explicitly confirmed)
     *
     * @throws SlotNoLongerAvailable
     * @throws BookingRuleViolation
     */
    public function handle(
        Service $service,
        Customer $customer,
        CarbonImmutable $startsAt,
        ?ShopMember $member,
        AppointmentSource $source,
        ?User $actor,
        ?string $customerNote = null,
        ?string $internalNote = null,
        bool $overrideAvailability = false,
        bool $allowDoubleBooking = false,
    ): Appointment {
        throw new LogicException('Not implemented yet.');
    }
}
