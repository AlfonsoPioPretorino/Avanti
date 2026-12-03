<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Calendar\Concerns;

use App\Domain\Tenancy\Impersonation;
use App\Enums\StaffPermission;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Never trust ids from the client: every record is re-loaded inside $this->shop (another shop's id is
 * a 404) and then authorised by the caller through AppointmentPolicy.
 *
 * @property Shop $shop
 */
trait LoadsShopAppointments
{
    protected function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** The current user's membership in this shop (virtual owner membership when impersonating). */
    protected function viewer(): ShopMember
    {
        $user = $this->user();
        $membership = app(Impersonation::class)->membershipFor($user, $this->shop) ?? $user->membershipFor($this->shop);
        abort_if($membership === null, 404);

        return $membership;
    }

    protected function canViewAllCalendars(ShopMember $viewer): bool
    {
        return $viewer->hasPermission(StaffPermission::ViewAllCalendars)
            || $viewer->hasPermission(StaffPermission::ManageAllAppointments);
    }

    protected function findAppointment(string $ulid): Appointment
    {
        return Appointment::query()
            ->where('appointments.shop_id', $this->shop->id)
            ->where('ulid', $ulid)
            ->firstOrFail();
    }

    protected function findMember(int|string $id): ShopMember
    {
        abort_unless(is_int($id) || ctype_digit($id), 404);

        return $this->shop->members()->whereKey((int) $id)->firstOrFail();
    }
}
