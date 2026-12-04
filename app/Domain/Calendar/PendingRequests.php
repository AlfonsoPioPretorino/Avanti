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
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Online booking requests waiting for the shop's answer (shops with manual approval): pending and not
 * started yet, limited to what the member may see (Appointment::visibleTo), soonest first. Shown as the
 * badge on "Richieste" in the shop navigation, as the compact banner on the calendar and the dashboard
 * and as the paginated page /gestione/{shop}/richieste (App\Livewire\Shop\Requests\RequestIndex).
 */
final class PendingRequests
{
    /** Period filter of the requests page: every future request, today's, or this week's (Monday–Sunday). */
    public const string PERIOD_ALL = '';

    public const string PERIOD_TODAY = 'oggi';

    public const string PERIOD_WEEK = 'settimana';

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

    /**
     * query() narrowed to one member and / or a period in the shop timezone (days converted to UTC here).
     * The member must already be checked against what the viewer may see; visibleTo() still applies.
     *
     * @return Builder<Appointment>
     */
    public static function filtered(ShopMember $viewer, Shop $shop, ?int $memberId = null, string $period = self::PERIOD_ALL, ?CarbonImmutable $now = null): Builder
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $query = self::query($viewer, $now);

        if ($memberId !== null) {
            $query->where('appointments.shop_member_id', $memberId);
        }

        $local = $now->setTimezone($shop->timezone);
        $until = match ($period) {
            self::PERIOD_TODAY => $local->startOfDay()->addDay(),
            self::PERIOD_WEEK => $local->startOfWeek(CarbonInterface::MONDAY)->startOfDay()->addWeek(),
            default => null,
        };

        if ($until !== null) {
            $query->where('appointments.starts_at', '<', $until->utc());
        }

        return $query;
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
