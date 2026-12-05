<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Domain\Booking\ShopCalendar;
use App\Domain\Hours\EffectiveSchedule;
use App\Domain\Hours\TimeRange;
use App\Domain\Hours\WeeklySchedule;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\WorkingHour;

/**
 * Team view of the shop calendar: ONE local day with one column per member (FullCalendar's resource
 * views are a paid plugin, so the browser draws the columns itself, see resources/js/calendar-team.js).
 *
 * Columns: active bookable members (sort order, then name), plus any other member who has a visible
 * appointment that day (e.g. a member made inactive with bookings left), so no appointment is hidden.
 * Each column carries the member's photo (ShopMember::photoUrl) and effective working hours for that
 * weekday (EffectiveSchedule: own hours,
 * or the shop opening hours when the member has none). The visible time window is the union of those
 * hours (CalendarHours::window), or the shop's weekly window on a day nobody works.
 *
 * Only for viewers who may see every calendar (the caller checks); appointments still go through
 * CalendarFeed, so visibility and `editable` follow the same rules as the other views.
 */
final class TeamDay
{
    public function __construct(
        private readonly CalendarFeed $feed,
        private readonly CalendarBlocks $blocks,
    ) {}

    /**
     * @param  string  $date  local date "Y-m-d"
     * @return array{date: string, columns: list<array{id: int, name: string, color: string, photo: string|null, hours: list<array{start: string, end: string}>}>, slotMinTime: string, slotMaxTime: string, events: list<array<string, mixed>>, blocks: list<array<string, mixed>>}
     *
     * @throws \InvalidArgumentException on an invalid date
     */
    public function for(Shop $shop, ShopMember $viewer, string $date, bool $includeCancelled = false): array
    {
        $next = ShopCalendar::addDays($date, 1);
        [$fromUtc, $toUtc] = WallClock::dayRange($date, $next, $shop->timezone);

        $events = $this->feed->events($shop, $viewer, $fromUtc, $toUtc, null, $includeCancelled);
        $members = $this->members($shop, array_values(array_unique(array_map(
            fn (array $event): int => (int) $event['extendedProps']['memberId'],
            $events,
        ))));

        $isoDay = ShopCalendar::parseDate($date)->dayOfWeekIso;
        $openingHours = EffectiveSchedule::forShop($shop);
        $workingHours = WorkingHour::query()
            ->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->whereIn('shop_member_id', array_map(fn (ShopMember $member): int => $member->id, $members))
            ->get()
            ->groupBy('shop_member_id');

        $columns = [];
        $min = null;
        $max = null;

        foreach ($members as $member) {
            $ranges = EffectiveSchedule::resolve(
                WeeklySchedule::fromRows($workingHours->get($member->id, [])),
                $openingHours,
            )->forDay($isoDay);

            foreach ($ranges as $range) {
                $min = min($min ?? $range->startMinutes, $range->startMinutes);
                $max = max($max ?? $range->endMinutes, $range->endMinutes);
            }

            $columns[] = [
                'id' => $member->id,
                'name' => $member->display_name,
                'color' => $member->calendar_color ?? '#78716C',
                // Owner-set staff photo, else the linked user's profile picture; null = initial in the header.
                'photo' => $member->photoUrl(),
                'hours' => array_map(fn (TimeRange $range): array => ['start' => $range->start(), 'end' => $range->end()], $ranges),
            ];
        }

        $window = $min === null
            ? array_intersect_key(CalendarHours::from($openingHours), ['slotMinTime' => true, 'slotMaxTime' => true])
            : CalendarHours::window($min, $max);

        return [
            'date' => $date,
            'columns' => $columns,
            ...$window,
            'events' => $events,
            'blocks' => [
                ...$this->blocks->closures($shop, $date, $next),
                ...$this->blocks->timeOffByMember($shop, array_column($columns, 'id'), $fromUtc, $toUtc),
            ],
        ];
    }

    /** True when the team view makes sense: at least two active bookable members. */
    public static function availableFor(Shop $shop): bool
    {
        return $shop->members()->where('is_active', true)->where('is_bookable', true)->limit(2)->count() >= 2;
    }

    /**
     * @param  list<int>  $withAppointments  members with a visible appointment that day
     * @return list<ShopMember>
     */
    private function members(Shop $shop, array $withAppointments): array
    {
        return $shop->members()
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('is_active', true)->where('is_bookable', true))
                ->orWhereIn('id', $withAppointments))
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->with('user:id,avatar_path')
            ->get(['id', 'shop_id', 'user_id', 'display_name', 'photo_path', 'calendar_color', 'sort_order'])
            ->all();
    }
}
