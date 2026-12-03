<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

use App\Domain\Booking\Availability;
use App\Domain\Booking\ShopCalendar;
use App\Domain\Booking\Slot;
use App\Domain\Hours\LocalDateTime;
use App\Domain\Hours\WeeklySchedule;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Day strip and slot list for the customer pickers (booking wizard, reschedule), on top of the
 * booking engine (App\Domain\Booking\Availability, docs/04-BOOKING-ENGINE.md §8): pages of
 * STRIP_DAYS shop-local days from today up to the horizon, and the online slots of one day with
 * local "HH:MM" labels. On the fall-back night the repeated hour is labelled "(ora legale)" /
 * "(ora solare)" so both 02:xx slots stay distinguishable.
 */
final class CustomerSlots
{
    public const int STRIP_DAYS = 14;

    public function __construct(private readonly Availability $availability) {}

    /** Today (shop-local). */
    public function today(Shop $shop, ?CarbonImmutable $now = null): string
    {
        return ($now ?? CarbonImmutable::now())->setTimezone($shop->timezone)->format('Y-m-d');
    }

    /** Last bookable local date (today + horizon, inclusive). */
    public function lastDate(Shop $shop, ?CarbonImmutable $now = null): string
    {
        return $this->calendar($shop)->lastBookableDate($now ?? CarbonImmutable::now());
    }

    public function lastPage(Shop $shop, ?CarbonImmutable $now = null): int
    {
        $days = (int) ShopCalendar::parseDate($this->today($shop, $now))->diffInDays(ShopCalendar::parseDate($this->lastDate($shop, $now)));

        return intdiv(max(0, $days), self::STRIP_DAYS);
    }

    /** Page (0-based) of the strip that contains $date; null when outside today … horizon. */
    public function pageOf(Shop $shop, string $date, ?CarbonImmutable $now = null): ?int
    {
        if (! $this->isInRange($shop, $date, $now)) {
            return null;
        }

        $days = (int) ShopCalendar::parseDate($this->today($shop, $now))->diffInDays(ShopCalendar::parseDate($date));

        return intdiv($days, self::STRIP_DAYS);
    }

    public function isInRange(Shop $shop, string $date, ?CarbonImmutable $now = null): bool
    {
        try {
            ShopCalendar::parseDate($date);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $date >= $this->today($shop, $now) && $date <= $this->lastDate($shop, $now);
    }

    /**
     * @return list<DayOption>
     */
    public function strip(Shop $shop, Service $service, ?ShopMember $member, int $page, ?CarbonImmutable $now = null, ?int $ignoreAppointmentId = null): array
    {
        $now ??= CarbonImmutable::now();
        $page = max(0, min($page, $this->lastPage($shop, $now)));
        $from = ShopCalendar::addDays($this->today($shop, $now), $page * self::STRIP_DAYS);
        $last = $this->lastDate($shop, $now);
        $count = min(self::STRIP_DAYS, (int) ShopCalendar::parseDate($from)->diffInDays(ShopCalendar::parseDate($last)) + 1);

        $days = [];
        foreach ($this->availability->daysWithAvailability($shop, $service, $member, $from, max(1, $count), $now, $ignoreAppointmentId) as $date => $available) {
            $noon = LocalDateTime::toUtc($date, '12:00', $shop->timezone);
            $days[] = new DayOption(
                $date,
                DateFormat::weekdayShort($noon, $shop->timezone),
                $noon->setTimezone($shop->timezone)->format('d/m'),
                DateFormat::longDate($noon, $shop->timezone),
                $available,
            );
        }

        return $days;
    }

    /**
     * Bookable online slots of a shop-local day, labelled for display.
     *
     * @return list<SlotOption>
     */
    public function slots(Shop $shop, Service $service, ?ShopMember $member, string $date, ?CarbonImmutable $now = null, ?int $ignoreAppointmentId = null): array
    {
        if (! $this->isInRange($shop, $date, $now)) {
            return [];
        }

        $slots = $this->availability->slotsForDay($shop, $service, $member, $date, $now, $ignoreAppointmentId);
        $tz = $shop->timezone;

        $counts = array_count_values(array_map(fn (Slot $s): string => $s->startsAt->setTimezone($tz)->format('H:i'), $slots));

        return array_map(function (Slot $slot) use ($tz, $counts): SlotOption {
            $local = $slot->startsAt->setTimezone($tz);
            $time = $local->format('H:i');
            $label = ($counts[$time] ?? 0) > 1
                ? __('booking_flow.slots.ambiguous', ['time' => $time, 'zone' => __($local->isDST() ? 'booking_flow.slots.summer_time' : 'booking_flow.slots.standard_time')])
                : $time;

            return SlotOption::fromSlot($slot, $label, __('booking_flow.slots.aria', [
                'date' => DateFormat::longDate($slot->startsAt, $tz),
                'time' => $label,
            ]));
        }, $slots);
    }

    /**
     * The server-side slot matching a key sent by the browser, or null when it is not (any more) offered.
     */
    public function find(Shop $shop, Service $service, ?ShopMember $member, mixed $key, ?CarbonImmutable $now = null, ?int $ignoreAppointmentId = null): ?SlotOption
    {
        $start = SlotOption::parseKey($key);

        if ($start === null) {
            return null;
        }

        $date = $start->setTimezone($shop->timezone)->format('Y-m-d');

        foreach ($this->slots($shop, $service, $member, $date, $now, $ignoreAppointmentId) as $slot) {
            if ($slot->key === $key) {
                return $slot;
            }
        }

        return null;
    }

    /** Calendar without hours, for date arithmetic only (no queries). */
    private function calendar(Shop $shop): ShopCalendar
    {
        return new ShopCalendar($shop->timezone, WeeklySchedule::empty(), [], $shop->booking_settings);
    }
}
