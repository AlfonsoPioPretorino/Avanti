<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Domain\Booking\ShopCalendar;
use App\Models\Closure;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;

/**
 * Times nobody can be booked, as FullCalendar background events for one visible range (shop-local
 * wall clock, see WallClock):
 *
 * - shop closures (incl. accepted holidays) over whole days, or only their time range on each day for
 *   time-range closures, labelled "Chiuso · {reason}";
 * - time off of ONE member, shaded and labelled "Assente", when the calendar shows that member alone
 *   (filter, staff pinned to their own calendar, or a shop with a single bookable member);
 * - in the "everyone" view of a bigger team, every member's time off as a light strip labelled
 *   "{name} assente" in the member's colour: the day columns are shared, and shading them for one absent
 *   person would look like the shop is closed.
 *
 * The time-off reason is never shown: it can be personal, and colleagues who may view all calendars would
 * read it.
 *
 * Display only: booking rules (closures, time off) are enforced by the booking engine.
 */
final class CalendarBlocks
{
    /**
     * @param  string  $fromDate  first local date shown ("Y-m-d")
     * @param  string  $toDate  first local date NOT shown ("Y-m-d")
     * @return list<array<string, mixed>>
     */
    public function events(Shop $shop, ?ShopMember $member, string $fromDate, string $toDate, CarbonImmutable $fromUtc, CarbonImmutable $toUtc): array
    {
        $events = $this->closures($shop, $fromDate, $toDate);

        $member ??= $this->onlyBookableMember($shop);

        if ($member === null) {
            // "Everyone" view of a bigger team: who is away, as a light labelled strip in the member's colour
            // (no shading: the shop is open for the others). Only for viewers who may see every calendar
            // (the caller passes a member otherwise).
            $timeOffs = TimeOff::query()
                ->withoutGlobalScopes()
                ->where('time_offs.shop_id', $shop->id)
                ->where('time_offs.starts_at', '<', $toUtc->utc())
                ->where('time_offs.ends_at', '>', $fromUtc->utc())
                ->whereHas('member', fn ($q) => $q->withoutGlobalScopes()->where('is_active', true))
                ->with(['member' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'display_name', 'calendar_color'])])
                ->orderBy('time_offs.starts_at')
                ->get();

            foreach ($timeOffs as $timeOff) {
                $events[] = [
                    'id' => 'time-off-'.$timeOff->id,
                    'start' => WallClock::format($timeOff->starts_at, $shop->timezone),
                    'end' => WallClock::format($timeOff->ends_at, $shop->timezone),
                    'display' => 'background',
                    'title' => __('calendar.unavailable.everyone_time_off', ['member' => $timeOff->member->display_name ?? '']),
                    'classNames' => ['avanti-block', 'avanti-time-off-member'],
                    'extendedProps' => ['color' => $timeOff->member->calendar_color ?? '#78716C'],
                ];
            }
        } else {
            $timeOffs = TimeOff::query()
                ->withoutGlobalScopes()
                ->where('shop_id', $shop->id)
                ->where('shop_member_id', $member->id)
                ->where('starts_at', '<', $toUtc->utc())
                ->where('ends_at', '>', $fromUtc->utc())
                ->orderBy('starts_at')
                ->get();

            foreach ($timeOffs as $timeOff) {
                $events[] = [
                    'id' => 'time-off-'.$timeOff->id,
                    'start' => WallClock::format($timeOff->starts_at, $shop->timezone),
                    'end' => WallClock::format($timeOff->ends_at, $shop->timezone),
                    'display' => 'background',
                    'title' => __('calendar.blocks.time_off'),
                    'classNames' => ['avanti-block', 'avanti-time-off'],
                ];
            }
        }

        return $events;
    }

    /**
     * Shop closures over [$fromDate, $toDate) as background events (whole days, or the time range on each
     * visible day for time-range closures).
     *
     * @return list<array<string, mixed>>
     */
    public function closures(Shop $shop, string $fromDate, string $toDate): array
    {
        $events = [];

        $closures = Closure::query()
            ->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->whereDate('starts_on', '<', $toDate)
            ->whereDate('ends_on', '>=', $fromDate)
            ->orderBy('starts_on')
            ->get();

        foreach ($closures as $closure) {
            $reason = trim((string) $closure->reason);
            $title = $reason === '' ? __('calendar.blocks.closed') : __('calendar.blocks.closed_reason', ['reason' => $reason]);

            if (! $closure->isPartial()) {
                $events[] = [
                    'id' => 'closure-'.$closure->id,
                    'start' => $closure->starts_on->format('Y-m-d').'T00:00:00',
                    'end' => $closure->ends_on->addDay()->format('Y-m-d').'T00:00:00',
                    'display' => 'background',
                    'title' => $title,
                    'classNames' => ['avanti-block', 'avanti-closure'],
                ];

                continue;
            }

            // Time-range closure: one block per visible day, on the local wall clock.
            $day = max($closure->starts_on->format('Y-m-d'), $fromDate);
            $last = min($closure->ends_on->format('Y-m-d'), ShopCalendar::addDays($toDate, -1));

            for (; $day <= $last; $day = ShopCalendar::addDays($day, 1)) {
                $events[] = [
                    'id' => 'closure-'.$closure->id.'-'.$day,
                    'start' => $day.'T'.substr((string) $closure->from_time, 0, 8),
                    'end' => $day.'T'.substr((string) $closure->to_time, 0, 8),
                    'display' => 'background',
                    'title' => $title,
                    'classNames' => ['avanti-block', 'avanti-closure'],
                ];
            }
        }

        return $events;
    }

    /**
     * Time off of the given members (team view: one column each), tagged with `memberId`. Reason never shown.
     *
     * @param  list<int>  $memberIds  members of $shop
     * @return list<array<string, mixed>>
     */
    public function timeOffByMember(Shop $shop, array $memberIds, CarbonImmutable $fromUtc, CarbonImmutable $toUtc): array
    {
        if ($memberIds === []) {
            return [];
        }

        return TimeOff::query()
            ->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->whereIn('shop_member_id', $memberIds)
            ->where('starts_at', '<', $toUtc->utc())
            ->where('ends_at', '>', $fromUtc->utc())
            ->orderBy('starts_at')
            ->get()
            ->map(fn (TimeOff $timeOff): array => [
                'id' => 'time-off-'.$timeOff->id,
                'start' => WallClock::format($timeOff->starts_at, $shop->timezone),
                'end' => WallClock::format($timeOff->ends_at, $shop->timezone),
                'display' => 'background',
                'title' => __('calendar.blocks.time_off'),
                'classNames' => ['avanti-block', 'avanti-time-off'],
                'extendedProps' => ['memberId' => $timeOff->shop_member_id],
            ])
            ->values()
            ->all();
    }

    /** The shop's only active bookable member, if there is exactly one ("everyone" = that person). */
    private function onlyBookableMember(Shop $shop): ?ShopMember
    {
        $members = ShopMember::query()
            ->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->where('is_active', true)
            ->where('is_bookable', true)
            ->limit(2)
            ->get();

        return $members->count() === 1 ? $members->first() : null;
    }
}
