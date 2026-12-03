<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Hours\LocalDateTime;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Online slots of one shop-local day (docs/04-BOOKING-ENGINE.md §3). Pure.
 *
 * - Candidate service starts lie on the LOCAL clock grid of `slot_interval_minutes`, anchored at
 *   local midnight (09:00, 09:15, …). Local times that do not exist (spring forward) are skipped;
 *   local times that happen twice (fall back) yield two distinct UTC candidates.
 * - A candidate is valid when [start − buffer_before, start + duration + buffer_after) fits inside one
 *   free interval of the member, start ≥ now + lead time, and the day is within today … today + horizon.
 * - Several members: one Slot per start time, `staffIds` in fair order (fewest active appointments
 *   starting that local day, then sort_order, then id).
 */
final class SlotFinder
{
    /**
     * @param  list<StaffCalendar>  $staff
     * @return list<Slot>
     */
    public function find(ShopCalendar $shop, array $staff, ServiceTiming $timing, string $date, CarbonImmutable $now): array
    {
        if ($staff === [] || ! $this->isBookableDate($shop, $date, $now)) {
            return [];
        }

        $earliest = $shop->earliestOnlineStart($now)->getTimestamp();
        $grid = array_values(array_filter(
            self::localGrid($date, $shop->timezone, $shop->settings->slotIntervalMinutes),
            fn (CarbonImmutable $start): bool => $start->getTimestamp() >= $earliest,
        ));

        /** @var array<int, array{start: CarbonImmutable, staff: list<int>}> $byStart */
        $byStart = [];

        foreach (self::fairOrder($shop, $staff, $date) as $member) {
            $free = DayAvailability::free($shop, $member, $date, online: true);

            if ($free->isEmpty()) {
                continue;
            }

            foreach ($grid as $start) {
                if ($free->contains($timing->blockedFor($start))) {
                    $ts = $start->getTimestamp();
                    $byStart[$ts] ??= ['start' => $start, 'staff' => []];
                    $byStart[$ts]['staff'][] = $member->memberId;
                }
            }
        }

        ksort($byStart);

        return array_values(array_map(function (array $entry) use ($timing): Slot {
            $blocked = $timing->blockedFor($entry['start']);

            return new Slot($entry['start'], $timing->serviceEnd($entry['start']), $blocked->start, $blocked->end, $entry['staff']);
        }, $byStart));
    }

    /** Today (shop-local) … today + booking_horizon_days, both inclusive. */
    public function isBookableDate(ShopCalendar $shop, string $date, CarbonImmutable $now): bool
    {
        return $date >= $shop->localDate($now) && $date <= $shop->lastBookableDate($now);
    }

    /**
     * Members in assignment preference order for $date: fewest active appointments starting that
     * local day, then sort_order, then id.
     *
     * @param  list<StaffCalendar>  $staff
     * @return list<StaffCalendar>
     */
    public static function fairOrder(ShopCalendar $shop, array $staff, string $date): array
    {
        $day = $shop->dayInterval($date);
        $keyed = array_map(fn (StaffCalendar $s): array => [[$s->appointmentsStartingIn($day), $s->sortOrder, $s->memberId], $s], $staff);
        usort($keyed, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_map(fn (array $pair): StaffCalendar => $pair[1], $keyed);
    }

    /**
     * UTC instants of a local day whose local wall-clock time is a multiple of $intervalMinutes from
     * local midnight, ascending and unique.
     *
     * @return list<CarbonImmutable>
     */
    public static function localGrid(string $date, string $timezone, int $intervalMinutes): array
    {
        if ($intervalMinutes < 1 || $intervalMinutes > 1440) {
            throw new InvalidArgumentException("Invalid slot interval [{$intervalMinutes}].");
        }

        $instants = [];

        for ($minutes = 0; $minutes < 1440; $minutes += $intervalMinutes) {
            $time = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            $wall = $date.' '.$time;
            // Earlier occurrence for ambiguous times; shifted forward for non-existent ones.
            $first = LocalDateTime::toUtc($date, $time, $timezone);

            foreach ([$first, $first->addHour()] as $candidate) {
                if ($candidate->setTimezone($timezone)->format('Y-m-d H:i') === $wall) {
                    $instants[$candidate->getTimestamp()] = $candidate;
                }
            }
        }

        ksort($instants);

        return array_values($instants);
    }
}
