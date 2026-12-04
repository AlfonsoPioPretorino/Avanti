<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Domain\Booking\Interval;
use App\Domain\Booking\ShopCalendar;
use App\Domain\Hours\LocalDateTime;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Upcoming appointments that can no longer happen as booked: active (pending/confirmed), not over yet,
 * within the next LOOKAHEAD_DAYS, and overlapping (service time)
 *
 * - a time off of their member, or
 * - a shop closure (whole days, or the time range of a time-range closure),
 *
 * added AFTER the appointment was booked. An appointment put inside an absence or a closure on purpose
 * (manual booking with override, created after it) is not reported. They stay reported until they are
 * moved, cancelled, or the absence / closure is removed. Limited to what the viewer may see
 * (Appointment::visibleTo), soonest first.
 *
 * Shown as the alert banner on every shop page (App\Livewire\Shop\UnavailableAppointmentsBanner), right
 * after adding an absence or a closure, and as highlighted cards on the calendar.
 */
final class UnavailableAppointments
{
    public const int LOOKAHEAD_DAYS = 90;

    private function __construct() {}

    /**
     * Each row carries `time_off_conflict` (1 when it overlaps an absence of its member, else null; otherwise
     * the reason is a closure).
     *
     * @return Builder<Appointment>
     */
    public static function query(Shop $shop, ShopMember $viewer, ?CarbonImmutable $now = null): Builder
    {
        $now = ($now ?? CarbonImmutable::now())->utc();
        $closures = self::closureIntervals($shop, $now);

        return Appointment::query()
            ->withoutGlobalScopes()
            ->visibleTo($viewer)
            ->where('appointments.shop_id', $shop->id)
            ->whereIn('appointments.status', AppointmentStatus::activeValues())
            ->where('appointments.ends_at', '>', $now)
            ->where('appointments.starts_at', '<', $now->addDays(self::LOOKAHEAD_DAYS))
            ->where(function (Builder $query) use ($closures): void {
                $query->whereExists(self::timeOffOverlap(...));

                foreach ($closures as [$interval, $createdAt]) {
                    $query->orWhere(fn (Builder $q) => $q
                        ->where('appointments.starts_at', '<', $interval->end)
                        ->where('appointments.ends_at', '>', $interval->start)
                        ->where('appointments.created_at', '<=', $createdAt));
                }
            })
            ->select('appointments.*')
            ->selectSub(fn (QueryBuilder $q) => self::timeOffOverlap($q->selectRaw('1')->limit(1)), 'time_off_conflict')
            ->orderBy('appointments.starts_at')
            ->orderBy('appointments.id');
    }

    /** Badge / banner count for the viewer. */
    public static function count(Shop $shop, ShopMember $viewer, ?CarbonImmutable $now = null): int
    {
        return self::query($shop, $viewer, $now)->count();
    }

    /** Correlated subquery: a time off of the appointment's member, overlapping it, added after it was booked. */
    private static function timeOffOverlap(QueryBuilder $query): QueryBuilder
    {
        return $query->from('time_offs')
            ->whereColumn('time_offs.shop_id', 'appointments.shop_id')
            ->whereColumn('time_offs.shop_member_id', 'appointments.shop_member_id')
            ->whereColumn('time_offs.starts_at', '<', 'appointments.ends_at')
            ->whereColumn('time_offs.ends_at', '>', 'appointments.starts_at')
            ->whereColumn('time_offs.created_at', '>=', 'appointments.created_at');
    }

    /**
     * Upcoming closures as UTC intervals within the lookahead, each with the closure's creation time.
     * Whole days: one interval; time-range closures: one interval per day (DST-safe, LocalDateTime).
     *
     * @return list<array{0: Interval, 1: CarbonImmutable}>
     */
    private static function closureIntervals(Shop $shop, CarbonImmutable $now): array
    {
        $tz = $shop->timezone;
        $today = $now->setTimezone($tz)->format('Y-m-d');
        $last = ShopCalendar::addDays($today, self::LOOKAHEAD_DAYS);

        $rows = DB::table('closures')
            ->where('shop_id', $shop->id)
            ->where('ends_on', '>=', $today)
            ->where('starts_on', '<=', $last)
            ->get(['starts_on', 'ends_on', 'from_time', 'to_time', 'created_at']);

        $intervals = [];

        foreach ($rows as $row) {
            $from = max(substr((string) $row->starts_on, 0, 10), $today);
            $to = min(substr((string) $row->ends_on, 0, 10), $last);
            $createdAt = CarbonImmutable::parse((string) $row->created_at, 'UTC');

            if ($row->from_time === null || $row->to_time === null) {
                $intervals[] = [new Interval(
                    LocalDateTime::startOfDayUtc($from, $tz),
                    LocalDateTime::startOfDayUtc(ShopCalendar::addDays($to, 1), $tz),
                ), $createdAt];

                continue;
            }

            for ($day = $from; $day <= $to; $day = ShopCalendar::addDays($day, 1)) {
                $start = LocalDateTime::toUtc($day, substr((string) $row->from_time, 0, 5), $tz);
                $end = LocalDateTime::toUtc($day, substr((string) $row->to_time, 0, 5), $tz);

                if ($end->greaterThan($start)) {
                    $intervals[] = [new Interval($start, $end), $createdAt];
                }
            }
        }

        return $intervals;
    }
}
