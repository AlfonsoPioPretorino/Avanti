<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffPermission;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Shop-side access to appointments (docs/01-PRODUCT-SPEC.md §2.1). Always uses the appointment's own
 * shop_id. Owners: everything. Staff: their own appointments; colleagues' with `view_all_calendars`
 * (see) / `manage_all_appointments` (change). Double booking: owner or `manage_all_appointments`.
 *
 * Customer-side abilities (`*AsCustomer`) are separate: the appointment's customer profile must be
 * linked to the user. Notice period and online rules are enforced by the actions, not here.
 */
class AppointmentPolicy
{
    use ResolvesShopMembership;

    /** Open the calendar / lists of a shop (rows are then filtered with Appointment::visibleTo()). */
    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    public function view(User $user, Appointment $appointment): bool
    {
        $membership = $this->membership($user, $appointment->shop_id);

        return $membership !== null && (
            $this->isOwn($membership, $appointment->shop_member_id)
            || $membership->hasPermission(StaffPermission::ViewAllCalendars)
            || $membership->hasPermission(StaffPermission::ManageAllAppointments)
        );
    }

    /**
     * Create an appointment for $member (manual booking). Usage:
     * Gate::authorize('create', [Appointment::class, $member]).
     */
    public function create(User $user, ShopMember $member): bool
    {
        return $this->canManageFor($user, $member->shop_id, $member->id);
    }

    /** Confirm, complete, no-show, cancel, reschedule, edit the internal note. */
    public function update(User $user, Appointment $appointment): bool
    {
        return $this->canManageFor($user, $appointment->shop_id, $appointment->shop_member_id);
    }

    /** Move an appointment to $target (another member) — needs the right on both members. */
    public function reassign(User $user, Appointment $appointment, ShopMember $target): bool
    {
        return $target->shop_id === $appointment->shop_id
            && $this->update($user, $appointment)
            && $this->canManageFor($user, $target->shop_id, $target->id);
    }

    /** Explicitly confirm a double booking (skip the overlap check). */
    public function doubleBook(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop)?->hasPermission(StaffPermission::ManageAllAppointments) ?? false;
    }

    /** "My appointments": the user is the appointment's customer. */
    public function viewAsCustomer(User $user, Appointment $appointment): bool
    {
        if ($user->isBlocked()) {
            return false;
        }

        $customerUserId = Customer::query()->withoutGlobalScopes()->withTrashed()
            ->whereKey($appointment->customer_id)->value('user_id');

        return $customerUserId !== null && (int) $customerUserId === (int) $user->getKey();
    }

    /** Cancel or reschedule from "my appointments" (CancelAppointment / RescheduleAppointment with byCustomer). */
    public function manageAsCustomer(User $user, Appointment $appointment): bool
    {
        return $appointment->isActive() && $this->viewAsCustomer($user, $appointment);
    }

    private function canManageFor(User $user, int $shopId, int $memberId): bool
    {
        $membership = $this->membership($user, $shopId);

        return $membership !== null && $membership->is_active && (
            $this->isOwn($membership, $memberId)
            || $membership->hasPermission(StaffPermission::ManageAllAppointments)
        );
    }

    private function isOwn(ShopMember $membership, int $memberId): bool
    {
        return $membership->exists && (int) $membership->getKey() === $memberId;
    }
}
