<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Domain\Tenancy\Impersonation;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Online booking requests waiting for the shop's answer (shops with manual approval): pending and not
 * started yet, limited to what the member may see (Appointment::visibleTo), soonest first. Shown as the
 * badge on "Calendario" in the shop navigation and as the list on the calendar and the dashboard.
 */
final class PendingRequests
{
    private function __construct() {}

    /**
     * @return Builder<Appointment>
     */
    public static function query(ShopMember $viewer, ?CarbonImmutable $now = null): Builder
    {
        return Appointment::query()
            ->withoutGlobalScopes()
            ->visibleTo($viewer)
            ->where('appointments.status', AppointmentStatus::Pending->value)
            ->where('appointments.starts_at', '>', ($now ?? CarbonImmutable::now())->utc())
            ->orderBy('appointments.starts_at')
            ->orderBy('appointments.id');
    }

    /** Badge count for the signed-in user in $shop; 0 without a usable membership. */
    public static function countFor(Shop $shop, ?User $user): int
    {
        $viewer = self::viewer($shop, $user);

        return $viewer === null ? 0 : self::query($viewer)->count();
    }

    /** The user's membership in $shop (the virtual one while a Super Admin impersonates). */
    public static function viewer(Shop $shop, ?User $user): ?ShopMember
    {
        if ($user === null || $user->isBlocked()) {
            return null;
        }

        return app(Impersonation::class)->membershipFor($user, $shop) ?? $user->membershipFor($shop);
    }
}
