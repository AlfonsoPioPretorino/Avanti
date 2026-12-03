<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Entry point of the booking engine for UIs and actions (docs/04-BOOKING-ENGINE.md).
 * CONTRACT — implemented in Phase 3 wave 1 (booking-engine agent). Signatures are fixed.
 */
final class Availability
{
    /**
     * Bookable online slots for one shop-local day ("Y-m-d"), for a member or "anyone" (null).
     * Applies opening ∩ working hours, closures, time off, active appointments, lead time, horizon.
     *
     * @return list<Slot>
     */
    public function slotsForDay(Shop $shop, Service $service, ?ShopMember $member, string $date, ?CarbonImmutable $now = null): array
    {
        throw new LogicException('Not implemented yet.');
    }

    /**
     * Light check for a calendar strip: local date "Y-m-d" => has at least one slot.
     *
     * @return array<string, bool>
     */
    public function daysWithAvailability(Shop $shop, Service $service, ?ShopMember $member, string $fromDate, int $days, ?CarbonImmutable $now = null): array
    {
        throw new LogicException('Not implemented yet.');
    }

    /**
     * Every rule a concrete blocked interval [$blockedStart, $blockedEnd) (UTC, buffers included)
     * breaks for this member. Empty = fits. `$online` adds lead time / horizon and the opening-hours
     * intersection; manual checks use the member's working hours only. `$ignoreAppointmentId`
     * excludes the appointment being rescheduled from the busy intervals.
     *
     * @return list<AvailabilityConflict>
     */
    public function conflictsFor(
        ShopMember $member,
        CarbonImmutable $blockedStart,
        CarbonImmutable $blockedEnd,
        bool $online,
        ?int $ignoreAppointmentId = null,
        ?CarbonImmutable $now = null,
    ): array {
        throw new LogicException('Not implemented yet.');
    }
}
