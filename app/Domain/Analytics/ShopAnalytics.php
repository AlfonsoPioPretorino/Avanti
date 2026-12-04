<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use App\Enums\AppointmentStatus;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Customer analytics of one shop (/gestione/{shop}/statistiche), computed from the appointments with
 * aggregate SQL: no extra tables, every query filtered on `shop_id` first. Owner-only (ShopPolicy::viewAnalytics).
 *
 * Definitions (also in docs/01-PRODUCT-SPEC.md §4.7 "Statistiche"):
 * - **Visit** = a `completed` appointment whose `starts_at` falls in the period. Only visits count for
 *   value, customers, frequency, busiest times and services.
 * - **Value / revenue** = sum of the snapshotted `price_cents` of the visits (VAT included); visits with
 *   "price on request" (null) count as visits but add nothing. Average ticket = revenue / priced visits.
 * - **Customers** = distinct customers with at least one visit in the period. **New** = their first
 *   visit ever at the shop (any member) is in the period; **returning** = they had a visit before it.
 * - **Visit frequency** = visits / customers, and the average interval between visits: for customers
 *   with ≥ 2 visits in the period, (last − first) / (visits − 1), averaged over them, in days.
 * - **No-show rate** = no_show / (completed + no_show) among appointments starting in the period;
 *   cancellations are excluded (the shop knew in advance). Null when there is nothing to compare.
 * - **Busiest days/hours** = visits per local weekday and local start hour in the shop timezone (TimeBuckets).
 * - **Not seen for a while** (lapsed) = customers whose last visit ever is more than N days before now
 *   (LAPSED_THRESHOLDS, default 60) and who have no upcoming pending/confirmed appointment; soft-deleted
 *   customers are left out. Shop-wide and independent of the period and of the member filter (a customer
 *   who now sees a colleague is not lost).
 *
 * The member filter restricts every period metric to that member's appointments; "new" still means new
 * to the shop. Results are cached for CACHE_SECONDS per shop, period, member, threshold and local day
 * (database cache store, plain arrays only: `cache.serializable_classes` is false).
 */
final readonly class ShopAnalytics
{
    public const int TOP_LIMIT = 10;

    public const int LAPSED_LIMIT = 20;

    public const int CACHE_SECONDS = 600;

    public const int DEFAULT_LAPSED_DAYS = 60;

    /** @var list<int> */
    public const array LAPSED_THRESHOLDS = [30, 60, 90, 180];

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    private CarbonImmutable $now;

    public function __construct(
        private Shop $shop,
        private AnalyticsPeriod $period,
        private ?int $memberId = null,
        private int $lapsedAfterDays = self::DEFAULT_LAPSED_DAYS,
        ?CarbonImmutable $now = null,
    ) {
        $this->from = $period->utcStart();
        $this->to = $period->utcEnd();
        $this->now = ($now ?? CarbonImmutable::now())->utc();
    }

    /** The whole report, cached briefly. */
    public function report(): AnalyticsReport
    {
        $key = implode(':', [
            'analytics', 'v1', $this->shop->id, $this->memberId ?? 'all', $this->period->from, $this->period->to,
            $this->lapsedAfterDays, $this->now->setTimezone($this->shop->timezone)->format('Y-m-d'),
        ]);

        /** @var array<string, mixed> $data */
        $data = Cache::remember($key, self::CACHE_SECONDS, fn (): array => $this->compute());

        return AnalyticsReport::fromArray($data);
    }

    /**
     * Every metric, uncached, as plain arrays (see AnalyticsReport::fromArray for the shape).
     *
     * @return array<string, mixed>
     */
    public function compute(): array
    {
        return [
            'summary' => $this->summary(),
            'top_by_visits' => $this->topCustomers('visits'),
            'top_by_value' => $this->topCustomers('revenue'),
            'busiest' => $this->busiest(),
            'services' => $this->services(),
            'lapsed' => $this->lapsed(),
        ];
    }

    /**
     * @return array{visits: int, revenue_cents: int, priced_visits: int, customers: int, new_customers: int,
     *     returning_customers: int, no_shows: int, no_show_rate: float|null, average_ticket_cents: int|null,
     *     visits_per_customer: float|null, average_interval_days: float|null}
     */
    public function summary(): array
    {
        $row = $this->periodQuery()
            ->whereIn('status', [AppointmentStatus::Completed->value, AppointmentStatus::NoShow->value])
            ->selectRaw(
                'COALESCE(SUM(status = ?), 0) AS visits, COALESCE(SUM(status = ?), 0) AS no_shows, '
                .'COALESCE(SUM(CASE WHEN status = ? THEN price_cents END), 0) AS revenue, '
                .'COALESCE(SUM(status = ? AND price_cents IS NOT NULL), 0) AS priced_visits, '
                .'COUNT(DISTINCT CASE WHEN status = ? THEN customer_id END) AS customers',
                [
                    AppointmentStatus::Completed->value, AppointmentStatus::NoShow->value, AppointmentStatus::Completed->value,
                    AppointmentStatus::Completed->value, AppointmentStatus::Completed->value,
                ],
            )
            ->first();

        $visits = (int) ($row->visits ?? 0);
        $noShows = (int) ($row->no_shows ?? 0);
        $revenue = (int) ($row->revenue ?? 0);
        $priced = (int) ($row->priced_visits ?? 0);
        $customers = (int) ($row->customers ?? 0);
        $new = $customers > 0 ? $this->newCustomers() : 0;

        return [
            'visits' => $visits,
            'revenue_cents' => $revenue,
            'priced_visits' => $priced,
            'customers' => $customers,
            'new_customers' => $new,
            'returning_customers' => $customers - $new,
            'no_shows' => $noShows,
            'no_show_rate' => $visits + $noShows > 0 ? $noShows / ($visits + $noShows) : null,
            'average_ticket_cents' => $priced > 0 ? intdiv($revenue + intdiv($priced, 2), $priced) : null,
            'visits_per_customer' => $customers > 0 ? $visits / $customers : null,
            'average_interval_days' => $this->averageIntervalDays(),
        ];
    }

    /**
     * Customers of the period whose first visit ever at the shop (any member) is inside the period.
     */
    private function newCustomers(): int
    {
        $periodCustomers = $this->visitsQuery()->select('customer_id')->distinct();

        $firstVisits = $this->shopQuery()
            ->where('status', AppointmentStatus::Completed->value)
            ->whereIn('customer_id', $periodCustomers)
            ->groupBy('customer_id')
            ->havingRaw('MIN(starts_at) >= ?', [$this->from])
            ->select('customer_id');

        return DB::query()->fromSub($firstVisits, 'first_visits')->count();
    }

    private function averageIntervalDays(): ?float
    {
        $gaps = $this->visitsQuery()
            ->groupBy('customer_id')
            ->havingRaw('COUNT(*) >= 2')
            ->selectRaw('TIMESTAMPDIFF(SECOND, MIN(starts_at), MAX(starts_at)) / (COUNT(*) - 1) AS gap');

        $average = DB::query()->fromSub($gaps, 'gaps')->avg('gap');

        return $average === null ? null : round((float) $average / 86400, 1);
    }

    /**
     * Top customers of the period by number of visits (ties: value, then most recent visit) or by value
     * (ties: visits, then most recent visit).
     *
     * @param  'visits'|'revenue'  $by
     * @return list<array{ulid: string, name: string, deleted: bool, visits: int, revenue_cents: int, last_visit_at: string}>
     */
    public function topCustomers(string $by): array
    {
        $second = $by === 'visits' ? 'revenue' : 'visits';

        $rows = $this->visitsQuery()
            ->join('customers', function ($join): void {
                $join->on('customers.id', '=', 'appointments.customer_id')
                    ->whereColumn('customers.shop_id', 'appointments.shop_id');
            })
            ->groupBy('customers.id')
            ->selectRaw(
                'customers.ulid, customers.first_name, customers.last_name, customers.deleted_at, '
                .'COUNT(*) AS visits, COALESCE(SUM(appointments.price_cents), 0) AS revenue, MAX(appointments.starts_at) AS last_visit_at'
            )
            ->orderByDesc($by)
            ->orderByDesc($second)
            ->orderByDesc('last_visit_at')
            ->orderBy('customers.id')
            ->limit(self::TOP_LIMIT)
            ->get();

        return $rows->map(fn (object $row): array => self::customerRow($row))->values()->all();
    }

    /**
     * Visits per local weekday and hour (see TimeBuckets).
     *
     * @return array{weekdays: array<int, int>, hours: array<int, int>}
     */
    public function busiest(): array
    {
        /** @var array<string, int> $counts */
        $counts = $this->visitsQuery()
            ->selectRaw("DATE_FORMAT(starts_at, '%Y-%m-%d %H') AS utc_hour, COUNT(*) AS visits")
            ->groupBy('utc_hour')
            ->pluck('visits', 'utc_hour')
            ->map(fn (mixed $visits): int => (int) $visits)
            ->all();

        return TimeBuckets::fromUtcHours($counts, $this->shop->timezone);
    }

    /**
     * Most booked services of the period (current service name, soft-deleted services included).
     *
     * @return list<array{name: string, visits: int, revenue_cents: int}>
     */
    public function services(): array
    {
        return $this->visitsQuery()
            ->join('services', 'services.id', '=', 'appointments.service_id')
            ->groupBy('services.id')
            ->selectRaw('services.name, COUNT(*) AS visits, COALESCE(SUM(appointments.price_cents), 0) AS revenue')
            ->orderByDesc('visits')
            ->orderByDesc('revenue')
            ->orderBy('services.name')
            ->limit(self::TOP_LIMIT)
            ->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->name,
                'visits' => (int) $row->visits,
                'revenue_cents' => (int) $row->revenue,
            ])
            ->values()
            ->all();
    }

    /**
     * Customers not seen for more than $lapsedAfterDays days (shop-wide), most valuable first.
     *
     * @return array{threshold_days: int, total: int, customers: list<array{ulid: string, name: string, deleted: bool, visits: int, revenue_cents: int, last_visit_at: string}>}
     */
    public function lapsed(): array
    {
        $cutoff = $this->now->subDays($this->lapsedAfterDays);

        $lastVisits = $this->shopQuery()
            ->where('status', AppointmentStatus::Completed->value)
            ->groupBy('customer_id')
            ->havingRaw('MAX(starts_at) < ?', [$cutoff])
            ->selectRaw('customer_id, COUNT(*) AS visits, COALESCE(SUM(price_cents), 0) AS revenue, MAX(starts_at) AS last_visit_at');

        $query = DB::query()
            ->fromSub($lastVisits, 'v')
            ->join('customers', 'customers.id', '=', 'v.customer_id')
            ->where('customers.shop_id', $this->shop->id)
            ->whereNull('customers.deleted_at')
            ->whereNotExists(function (Builder $upcoming): void {
                $upcoming->selectRaw('1')
                    ->from('appointments as upcoming')
                    ->whereColumn('upcoming.customer_id', 'v.customer_id')
                    ->where('upcoming.shop_id', $this->shop->id)
                    ->whereIn('upcoming.status', AppointmentStatus::activeValues())
                    ->where('upcoming.starts_at', '>=', $this->now);
            });

        $total = (clone $query)->count();

        $rows = $query
            ->select(['customers.ulid', 'customers.first_name', 'customers.last_name', 'customers.deleted_at', 'v.visits', 'v.revenue', 'v.last_visit_at'])
            ->orderByDesc('v.revenue')
            ->orderByDesc('v.visits')
            ->orderByDesc('v.last_visit_at')
            ->orderBy('customers.id')
            ->limit(self::LAPSED_LIMIT)
            ->get();

        return [
            'threshold_days' => $this->lapsedAfterDays,
            'total' => $total,
            'customers' => $rows->map(fn (object $row): array => self::customerRow($row))->values()->all(),
        ];
    }

    /** All appointments of the shop. */
    private function shopQuery(): Builder
    {
        return DB::table('appointments')->where('appointments.shop_id', $this->shop->id);
    }

    /** Appointments starting in the period (and of the member, when filtered), any status. */
    private function periodQuery(): Builder
    {
        return $this->shopQuery()
            ->where('appointments.starts_at', '>=', $this->from)
            ->where('appointments.starts_at', '<', $this->to)
            ->when($this->memberId !== null, fn (Builder $query) => $query->where('appointments.shop_member_id', $this->memberId));
    }

    /** Visits (completed appointments) of the period. */
    private function visitsQuery(): Builder
    {
        return $this->periodQuery()->where('appointments.status', AppointmentStatus::Completed->value);
    }

    /**
     * @return array{ulid: string, name: string, deleted: bool, visits: int, revenue_cents: int, last_visit_at: string}
     */
    private static function customerRow(object $row): array
    {
        return [
            'ulid' => (string) $row->ulid,
            'name' => trim($row->first_name.' '.($row->last_name ?? '')),
            'deleted' => $row->deleted_at !== null,
            'visits' => (int) $row->visits,
            'revenue_cents' => (int) $row->revenue,
            'last_visit_at' => (string) $row->last_visit_at,
        ];
    }
}
