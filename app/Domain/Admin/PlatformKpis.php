<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Enums\AppointmentStatus;
use App\Enums\ShopStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Platform KPIs for the Super Admin dashboard (docs/01-PRODUCT-SPEC.md §4.9). Five aggregate queries in
 * total, no per-shop loops; read through {@see self::cached()} (5 minutes) from the panel.
 *
 * Definitions:
 * - Shops: not soft-deleted, counted by status; "published" = active and published (publicly visible).
 * - Customers: registered = distinct accounts with at least one (non-deleted) customer profile;
 *   guests = non-deleted guest profiles (no account) with a phone or email. Profiles anonymised by a
 *   GDPR deletion have neither and are excluded. A guest booking at two shops counts twice (no link).
 * - Week (Monday–Sunday) and month are local days in the platform timezone (Europe/Rome, the
 *   timezone of every shop in the MVP), converted to UTC ranges [start, end) on `starts_at`.
 *   "Appointments" = pending + confirmed + completed + no-show; cancellations (by customer or shop)
 *   are counted separately.
 * - No-show rate: no_show / (completed + no_show) among appointments that started in the last 30
 *   days; null when there is nothing to compare.
 * - New users: accounts registered this week (GDPR-deleted ones excluded).
 *
 * Appointments and customers of soft-deleted shops are still counted (they did happen).
 */
final class PlatformKpis
{
    public const string TIMEZONE = 'Europe/Rome';

    public const string CACHE_KEY = 'admin.platform_kpis';

    public const int CACHE_SECONDS = 300;

    public const int NO_SHOW_WINDOW_DAYS = 30;

    /**
     * @return array{
     *     computed_at: string,
     *     shops: array{total: int, active: int, draft: int, suspended: int, published: int},
     *     customers: array{total: int, registered: int, guests: int},
     *     appointments: array{week: int, week_cancelled: int, month: int, month_cancelled: int},
     *     no_show: array{rate: float|null, no_show: int, completed: int},
     *     new_users_week: int,
     * }
     */
    public static function cached(): array
    {
        /** @var array{computed_at: string, shops: array{total: int, active: int, draft: int, suspended: int, published: int}, customers: array{total: int, registered: int, guests: int}, appointments: array{week: int, week_cancelled: int, month: int, month_cancelled: int}, no_show: array{rate: float|null, no_show: int, completed: int}, new_users_week: int} */
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => self::compute());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{
     *     computed_at: string,
     *     shops: array{total: int, active: int, draft: int, suspended: int, published: int},
     *     customers: array{total: int, registered: int, guests: int},
     *     appointments: array{week: int, week_cancelled: int, month: int, month_cancelled: int},
     *     no_show: array{rate: float|null, no_show: int, completed: int},
     *     new_users_week: int,
     * }
     */
    public static function compute(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $local = $now->setTimezone(self::TIMEZONE);

        // addWeek()/addMonth() keep the local 00:00, so DST weeks last 167 or 169 hours as they should.
        $weekStart = $local->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
        $weekEnd = $weekStart->addWeek();
        $monthStart = $local->startOfMonth()->startOfDay();
        $monthEnd = $monthStart->addMonthNoOverflow();

        $customers = self::customers();

        return [
            'computed_at' => $now->toIso8601String(),
            'shops' => self::shops(),
            'customers' => $customers,
            'appointments' => self::appointments($weekStart->utc(), $weekEnd->utc(), $monthStart->utc(), $monthEnd->utc()),
            'no_show' => self::noShow($now->subDays(self::NO_SHOW_WINDOW_DAYS), $now),
            'new_users_week' => DB::table('users')
                ->whereNull('deleted_at')
                ->where('created_at', '>=', $weekStart->utc())
                ->where('created_at', '<', $weekEnd->utc())
                ->count(),
        ];
    }

    /**
     * @return array{total: int, active: int, draft: int, suspended: int, published: int}
     */
    private static function shops(): array
    {
        $row = DB::table('shops')
            ->whereNull('deleted_at')
            ->selectRaw(
                'COUNT(*) AS total, COALESCE(SUM(status = ?), 0) AS active, COALESCE(SUM(status = ?), 0) AS draft, '
                .'COALESCE(SUM(status = ?), 0) AS suspended, COALESCE(SUM(status = ? AND is_published = 1), 0) AS published',
                [ShopStatus::Active->value, ShopStatus::Draft->value, ShopStatus::Suspended->value, ShopStatus::Active->value],
            )
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'active' => (int) ($row->active ?? 0),
            'draft' => (int) ($row->draft ?? 0),
            'suspended' => (int) ($row->suspended ?? 0),
            'published' => (int) ($row->published ?? 0),
        ];
    }

    /**
     * @return array{total: int, registered: int, guests: int}
     */
    private static function customers(): array
    {
        $row = DB::table('customers')
            ->whereNull('deleted_at')
            ->selectRaw(
                'COUNT(DISTINCT user_id) AS registered, '
                .'COALESCE(SUM(user_id IS NULL AND (email IS NOT NULL OR phone IS NOT NULL)), 0) AS guests',
            )
            ->first();

        $registered = (int) ($row->registered ?? 0);
        $guests = (int) ($row->guests ?? 0);

        return ['total' => $registered + $guests, 'registered' => $registered, 'guests' => $guests];
    }

    /**
     * One range scan covering both the week and the month (a week may straddle two months).
     *
     * @return array{week: int, week_cancelled: int, month: int, month_cancelled: int}
     */
    private static function appointments(CarbonImmutable $weekStart, CarbonImmutable $weekEnd, CarbonImmutable $monthStart, CarbonImmutable $monthEnd): array
    {
        $counted = [...AppointmentStatus::activeValues(), AppointmentStatus::Completed->value, AppointmentStatus::NoShow->value];
        $cancelled = [AppointmentStatus::CancelledByCustomer->value, AppointmentStatus::CancelledByShop->value];
        $inWeek = '(starts_at >= ? AND starts_at < ?)';
        $inMonth = '(starts_at >= ? AND starts_at < ?)';
        $countedIn = 'status IN ('.implode(', ', array_fill(0, count($counted), '?')).')';
        $cancelledIn = 'status IN ('.implode(', ', array_fill(0, count($cancelled), '?')).')';
        $week = [$weekStart, $weekEnd];
        $month = [$monthStart, $monthEnd];

        $row = DB::table('appointments')
            ->where('starts_at', '>=', $weekStart->min($monthStart))
            ->where('starts_at', '<', $weekEnd->max($monthEnd))
            ->selectRaw(
                "COALESCE(SUM({$inWeek} AND {$countedIn}), 0) AS week, "
                ."COALESCE(SUM({$inWeek} AND {$cancelledIn}), 0) AS week_cancelled, "
                ."COALESCE(SUM({$inMonth} AND {$countedIn}), 0) AS month, "
                ."COALESCE(SUM({$inMonth} AND {$cancelledIn}), 0) AS month_cancelled",
                [...$week, ...$counted, ...$week, ...$cancelled, ...$month, ...$counted, ...$month, ...$cancelled],
            )
            ->first();

        return [
            'week' => (int) ($row->week ?? 0),
            'week_cancelled' => (int) ($row->week_cancelled ?? 0),
            'month' => (int) ($row->month ?? 0),
            'month_cancelled' => (int) ($row->month_cancelled ?? 0),
        ];
    }

    /**
     * @return array{rate: float|null, no_show: int, completed: int}
     */
    private static function noShow(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = DB::table('appointments')
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->whereIn('status', [AppointmentStatus::Completed->value, AppointmentStatus::NoShow->value])
            ->selectRaw('COALESCE(SUM(status = ?), 0) AS no_show, COALESCE(SUM(status = ?), 0) AS completed', [
                AppointmentStatus::NoShow->value,
                AppointmentStatus::Completed->value,
            ])
            ->first();

        $noShow = (int) ($row->no_show ?? 0);
        $completed = (int) ($row->completed ?? 0);
        $total = $noShow + $completed;

        return [
            'rate' => $total === 0 ? null : round($noShow / $total * 100, 1),
            'no_show' => $noShow,
            'completed' => $completed,
        ];
    }
}
