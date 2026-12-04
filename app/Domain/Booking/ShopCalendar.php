<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Hours\LocalDateTime;
use App\Domain\Hours\TimeRange;
use App\Domain\Hours\WeeklySchedule;
use App\Domain\Shop\BookingSettings;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Everything the booking engine needs to know about a shop, already loaded (pure, no DB):
 * timezone, weekly opening hours, whole-day closures (inclusive local dates), time-range closures
 * (closed only in a local time range on each day of a date range) and booking settings.
 * All local ↔ UTC conversions of the engine go through here (DST rules: LocalDateTime).
 */
final readonly class ShopCalendar
{
    /**
     * @param  list<array{0: string, 1: string}>  $closures  [starts_on, ends_on] local "Y-m-d", inclusive
     * @param  list<array{0: string, 1: string, 2: TimeRange}>  $partialClosures  [starts_on, ends_on, local range]
     */
    public function __construct(
        public string $timezone,
        public WeeklySchedule $openingHours,
        public array $closures = [],
        public BookingSettings $settings = new BookingSettings,
        public array $partialClosures = [],
    ) {}

    public function isClosedOn(string $date): bool
    {
        foreach ($this->closures as [$from, $to]) {
            if ($from <= $date && $date <= $to) {
                return true;
            }
        }

        return false;
    }

    /** Time-range closures of a local day as UTC intervals (empty when there are none). */
    public function closedWindows(string $date): IntervalSet
    {
        $ranges = [];

        foreach ($this->partialClosures as [$from, $to, $range]) {
            if ($from <= $date && $date <= $to) {
                $ranges[] = $range;
            }
        }

        return $ranges === [] ? IntervalSet::empty() : $this->localRanges($date, $ranges);
    }

    /** Opening hours of a local day as UTC intervals (closures NOT applied). */
    public function openingWindows(string $date): IntervalSet
    {
        return $this->localRanges($date, $this->openingHours->forDay(self::isoDay($date)));
    }

    /**
     * Local wall-clock ranges of $date converted to UTC, DST-safe (see LocalDateTime).
     *
     * @param  list<TimeRange>  $ranges
     */
    public function localRanges(string $date, array $ranges): IntervalSet
    {
        $intervals = [];

        foreach ($ranges as $range) {
            $start = LocalDateTime::toUtc($date, $range->start(), $this->timezone);
            $end = LocalDateTime::toUtc($date, $range->end(), $this->timezone);

            // A range entirely inside the spring-forward gap collapses to nothing.
            if ($end->greaterThan($start)) {
                $intervals[] = new Interval($start, $end);
            }
        }

        return new IntervalSet($intervals);
    }

    /** [local midnight of $date, local midnight of the next day), in UTC. */
    public function dayInterval(string $date): Interval
    {
        return new Interval(
            LocalDateTime::startOfDayUtc($date, $this->timezone),
            LocalDateTime::startOfDayUtc(self::addDays($date, 1), $this->timezone),
        );
    }

    /** Local calendar date ("Y-m-d") of a UTC instant. */
    public function localDate(CarbonImmutable $instant): string
    {
        return $instant->setTimezone($this->timezone)->format('Y-m-d');
    }

    /** Last local date that can be booked online: today + booking_horizon_days (inclusive). */
    public function lastBookableDate(CarbonImmutable $now): string
    {
        return self::addDays($this->localDate($now), $this->settings->bookingHorizonDays);
    }

    public function earliestOnlineStart(CarbonImmutable $now): CarbonImmutable
    {
        return $now->utc()->addMinutes($this->settings->minLeadTimeMinutes);
    }

    public static function isoDay(string $date): int
    {
        return self::parseDate($date)->dayOfWeekIso;
    }

    /** Pure calendar arithmetic on a "Y-m-d" date (no timezone involved). */
    public static function addDays(string $date, int $days): string
    {
        return self::parseDate($date)->addDays($days)->format('Y-m-d');
    }

    public static function parseDate(string $date): CarbonImmutable
    {
        $parsed = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC')
            : null;

        if (! $parsed instanceof CarbonImmutable || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException("Invalid date [{$date}].");
        }

        return $parsed;
    }
}
