<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Hours\LocalDateTime;
use App\Domain\Hours\TimeRange;
use App\Domain\Hours\WeeklySchedule;
use App\Enums\AppointmentStatus;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Loads everything the engine needs for a shop + local date range in at most 5 queries
 * (docs/04-BOOKING-ENGINE.md §8): staff, opening + working hours (one UNION), closures, time off,
 * active appointments. Every query filters by shop_id explicitly (no reliance on the CurrentShop
 * scope), so it also works outside a shop context (public pages, jobs).
 */
final class AvailabilityLoader
{
    /**
     * Members who can be booked ONLINE for $service: active, bookable and assigned to it through
     * staff_service (a service with no assigned staff has nobody). `$member` restricts to that member
     * (empty staff when not eligible).
     */
    public function forService(Shop $shop, Service $service, ?ShopMember $member, string $fromDate, string $toDate, ?int $ignoreAppointmentId = null): AvailabilityData
    {
        $members = DB::table('shop_members')
            ->where('shop_members.shop_id', $shop->id)
            ->where('shop_members.is_active', true)
            ->where('shop_members.is_bookable', true)
            ->whereExists(fn (Builder $q) => $q->from('staff_service')
                ->whereColumn('staff_service.shop_member_id', 'shop_members.id')
                ->where('staff_service.service_id', $service->id)
                ->where('staff_service.shop_id', $shop->id))
            ->when($member !== null, fn (Builder $q) => $q->where('shop_members.id', $member?->id))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'sort_order'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'sort_order' => (int) $row->sort_order])
            ->all();

        return $this->load($shop, array_values($members), $fromDate, $toDate, $ignoreAppointmentId);
    }

    /**
     * One given member, whatever their active/bookable flags (manual bookings, conflict checks),
     * for the local day(s) touched by $around. `$ignoreAppointmentId` drops that appointment from
     * the busy intervals (rescheduling).
     */
    public function forMember(Shop $shop, ShopMember|int $member, Interval $around, ?int $ignoreAppointmentId = null): AvailabilityData
    {
        $members = match (true) {
            $member instanceof ShopMember => $member->shop_id === $shop->id ? [['id' => (int) $member->id, 'sort_order' => $member->sort_order]] : [],
            default => [['id' => $member, 'sort_order' => 0]],
        };

        $from = $around->start->setTimezone($shop->timezone)->format('Y-m-d');
        $to = $around->isEmpty() ? $from : $around->end->subSecond()->setTimezone($shop->timezone)->format('Y-m-d');

        return $this->load($shop, $members, $from, max($from, $to), $ignoreAppointmentId);
    }

    /**
     * @param  list<array{id: int, sort_order: int}>  $members
     */
    private function load(Shop $shop, array $members, string $fromDate, string $toDate, ?int $ignoreAppointmentId = null): AvailabilityData
    {
        $memberIds = array_column($members, 'id');
        $rangeStart = LocalDateTime::startOfDayUtc($fromDate, $shop->timezone);
        $rangeEnd = LocalDateTime::startOfDayUtc(ShopCalendar::addDays($toDate, 1), $shop->timezone);

        [$opening, $working] = $this->hours($shop, $memberIds);

        $closures = [];
        $partialClosures = [];

        foreach (DB::table('closures')
            ->where('shop_id', $shop->id)
            ->where('starts_on', '<=', $toDate)
            ->where('ends_on', '>=', $fromDate)
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get(['starts_on', 'ends_on', 'from_time', 'to_time']) as $row) {
            $dates = [substr((string) $row->starts_on, 0, 10), substr((string) $row->ends_on, 0, 10)];

            if ($row->from_time !== null && $row->to_time !== null) {
                $partialClosures[] = [...$dates, TimeRange::fromStrings((string) $row->from_time, (string) $row->to_time)];
            } else {
                $closures[] = $dates;
            }
        }

        $calendar = new ShopCalendar($shop->timezone, $opening, $closures, $shop->booking_settings, $partialClosures);

        if ($memberIds === []) {
            return new AvailabilityData($calendar, []);
        }

        /** @var array<int, list<Interval>> $timeOff */
        $timeOff = [];

        foreach (DB::table('time_offs')
            ->where('shop_id', $shop->id)
            ->whereIn('shop_member_id', $memberIds)
            ->where('starts_at', '<', $this->sql($rangeEnd))
            ->where('ends_at', '>', $this->sql($rangeStart))
            ->get(['shop_member_id', 'starts_at', 'ends_at']) as $row) {
            $timeOff[(int) $row->shop_member_id][] = new Interval($this->utc($row->starts_at), $this->utc($row->ends_at));
        }

        /** @var array<int, list<BusyAppointment>> $appointments */
        $appointments = [];

        foreach (DB::table('appointments')
            ->where('shop_id', $shop->id)
            ->whereIn('shop_member_id', $memberIds)
            ->whereIn('status', AppointmentStatus::activeValues())
            ->where('blocked_starts_at', '<', $this->sql($rangeEnd))
            ->where('blocked_ends_at', '>', $this->sql($rangeStart))
            ->when($ignoreAppointmentId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreAppointmentId))
            ->get(['id', 'shop_member_id', 'starts_at', 'blocked_starts_at', 'blocked_ends_at']) as $row) {
            $appointments[(int) $row->shop_member_id][] = new BusyAppointment(
                (int) $row->id,
                (int) $row->shop_member_id,
                $this->utc($row->starts_at),
                new Interval($this->utc($row->blocked_starts_at), $this->utc($row->blocked_ends_at)),
            );
        }

        $staff = array_map(fn (array $m): StaffCalendar => new StaffCalendar(
            $m['id'],
            $m['sort_order'],
            $working[$m['id']] ?? WeeklySchedule::empty(),
            new IntervalSet($timeOff[$m['id']] ?? []),
            $appointments[$m['id']] ?? [],
        ), $members);

        return new AvailabilityData($calendar, $staff);
    }

    /**
     * Opening hours of the shop and working hours of the members, in ONE query (UNION ALL).
     *
     * @param  list<int>  $memberIds
     * @return array{0: WeeklySchedule, 1: array<int, WeeklySchedule>}
     */
    private function hours(Shop $shop, array $memberIds): array
    {
        $query = DB::table('opening_hours')
            ->where('shop_id', $shop->id)
            ->select([DB::raw('0 as shop_member_id'), 'day_of_week', 'opens_at as start', 'closes_at as end']);

        if ($memberIds !== []) {
            $query->unionAll(DB::table('working_hours')
                ->where('shop_id', $shop->id)
                ->whereIn('shop_member_id', $memberIds)
                ->select(['shop_member_id', 'day_of_week', 'starts_at as start', 'ends_at as end']));
        }

        /** @var array<int, array<int, list<TimeRange>>> $ranges member id (0 = shop) => day => ranges */
        $ranges = [];

        foreach ($query->get() as $row) {
            $ranges[(int) $row->shop_member_id][(int) $row->day_of_week][] = TimeRange::fromStrings((string) $row->start, (string) $row->end);
        }

        $opening = new WeeklySchedule($ranges[0] ?? []);
        unset($ranges[0]);

        return [$opening, array_map(fn (array $days): WeeklySchedule => new WeeklySchedule($days), $ranges)];
    }

    private function utc(mixed $value): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $value, 'UTC');
    }

    private function sql(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Y-m-d H:i:s');
    }
}
