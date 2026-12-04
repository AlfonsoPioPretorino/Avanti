<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Models\Closure;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;

/**
 * Times nobody can be booked, as FullCalendar background events for one visible range (shop-local
 * wall clock, see WallClock):
 *
 * - shop closures (incl. accepted holidays) over whole days, labelled "Chiuso · {reason}";
 * - time off of ONE member, labelled "Assente", only when the calendar shows that member alone (filter,
 *   staff pinned to their own calendar, or a shop with a single bookable member). In the "everyone"
 *   view of a bigger team the day columns are shared, and shading them for one absent person would look
 *   like the shop is closed. The time-off reason is never shown: it can be personal, and colleagues who
 *   may view all calendars would read it.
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
            $events[] = [
                'id' => 'closure-'.$closure->id,
                'start' => $closure->starts_on->format('Y-m-d').'T00:00:00',
                'end' => $closure->ends_on->addDay()->format('Y-m-d').'T00:00:00',
                'display' => 'background',
                'title' => $reason === '' ? __('calendar.blocks.closed') : __('calendar.blocks.closed_reason', ['reason' => $reason]),
                'classNames' => ['avanti-block', 'avanti-closure'],
            ];
        }

        $member ??= $this->onlyBookableMember($shop);

        if ($member !== null) {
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
