<?php

declare(strict_types=1);

namespace App\Domain\Dashboard;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Read model of the shop home (/gestione/{shop}): today's appointments, the next one and this
 * week's counts, all limited to what the member may see (Appointment::visibleTo()).
 *
 * "Today" and "this week" (Monday–Sunday) are days in the shop timezone; they are converted to UTC
 * ranges [start, end) once, here, and compared with `starts_at` (UTC). An appointment at 23:30 local
 * belongs to that local day even though it is already the next day in UTC (or vice versa).
 * Three queries in total, relations eager-loaded.
 */
final readonly class ShopDashboardSummary
{
    /**
     * @param  Collection<int, Appointment>  $today  active, completed and no-show, by start time
     * @param  array{booked: int, pending: int, cancelled: int, no_show: int}  $week
     */
    private function __construct(
        public CarbonImmutable $day,
        public CarbonImmutable $weekStart,
        public CarbonImmutable $weekEnd,
        public Collection $today,
        public ?Appointment $next,
        public array $week,
    ) {}

    public static function for(Shop $shop, ShopMember $membership, ?CarbonImmutable $now = null): self
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $local = $now->setTimezone($shop->timezone);

        // addDay()/addWeek() keep the wall-clock 00:00, so DST days last 23 or 25 hours as they should.
        $dayStart = $local->startOfDay();
        $dayEnd = $dayStart->addDay();
        $weekStart = $local->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
        $weekEnd = $weekStart->addWeek();

        $today = Appointment::query()
            ->visibleTo($membership)
            ->where('starts_at', '>=', $dayStart->utc())
            ->where('starts_at', '<', $dayEnd->utc())
            ->whereIn('status', [...AppointmentStatus::activeValues(), AppointmentStatus::Completed->value, AppointmentStatus::NoShow->value])
            ->with(['customer:id,shop_id,ulid,first_name,last_name,deleted_at', 'member:id,shop_id,display_name,calendar_color'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $next = Appointment::query()
            ->visibleTo($membership)
            ->active()
            ->where('starts_at', '>=', $now)
            ->with(['customer:id,shop_id,ulid,first_name,last_name,deleted_at', 'member:id,shop_id,display_name,calendar_color'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->first();

        return new self(
            day: $dayStart,
            weekStart: $weekStart,
            weekEnd: $weekEnd->subDay(),
            today: $today,
            next: $next,
            week: self::weekCounts($membership, $weekStart->utc(), $weekEnd->utc()),
        );
    }

    /**
     * booked = pending + confirmed + completed; cancelled = by customer or by shop.
     *
     * @return array{booked: int, pending: int, cancelled: int, no_show: int}
     */
    private static function weekCounts(ShopMember $membership, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $booked = [...AppointmentStatus::activeValues(), AppointmentStatus::Completed->value];
        $cancelled = [AppointmentStatus::CancelledByCustomer->value, AppointmentStatus::CancelledByShop->value];

        $row = Appointment::query()
            ->visibleTo($membership)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->selectRaw(
                'COALESCE(SUM(status IN (?, ?, ?)), 0) AS booked, COALESCE(SUM(status = ?), 0) AS pending, '
                .'COALESCE(SUM(status IN (?, ?)), 0) AS cancelled, COALESCE(SUM(status = ?), 0) AS no_show',
                [...$booked, AppointmentStatus::Pending->value, ...$cancelled, AppointmentStatus::NoShow->value],
            )
            ->toBase()
            ->first();

        return [
            'booked' => (int) ($row->booked ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            'cancelled' => (int) ($row->cancelled ?? 0),
            'no_show' => (int) ($row->no_show ?? 0),
        ];
    }
}
