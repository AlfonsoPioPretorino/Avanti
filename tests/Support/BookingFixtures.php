<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Booking\BusyAppointment;
use App\Domain\Booking\Interval;
use App\Domain\Booking\IntervalSet;
use App\Domain\Booking\ShopCalendar;
use App\Domain\Booking\Slot;
use App\Domain\Booking\StaffCalendar;
use App\Domain\Hours\TimeRange;
use App\Domain\Hours\WeeklySchedule;
use App\Domain\Shop\BookingSettings;
use Carbon\CarbonImmutable;

/**
 * Builders for the pure booking-engine objects, shared by the booking unit tests.
 * Times are written as "Y-m-d H:i" strings, in UTC unless the helper says local.
 */
final class BookingFixtures
{
    public const string TZ = 'Europe/Rome';

    public static function utc(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'UTC');
    }

    /** Local wall-clock time in Europe/Rome, as a UTC instant. */
    public static function local(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, self::TZ)->utc();
    }

    public static function interval(string $start, string $end): Interval
    {
        return new Interval(self::utc($start), self::utc($end));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs  UTC start/end pairs
     */
    public static function set(array $pairs): IntervalSet
    {
        return new IntervalSet(array_map(fn (array $p): Interval => self::interval($p[0], $p[1]), $pairs));
    }

    /**
     * @param  array<int, list<array{0: string, 1: string}>>|null  $opening  ISO day => [[start, end], …]; null = every day 09:00–18:00
     * @param  list<array{0: string, 1: string}>  $closures
     * @param  array<string, mixed>  $settings  booking settings overrides (snake_case)
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $partialClosures  [from date, to date, local start, local end]
     */
    public static function shop(?array $opening = null, array $closures = [], array $settings = [], array $partialClosures = []): ShopCalendar
    {
        $opening ??= array_fill_keys(range(1, 7), [['09:00', '18:00']]);

        return new ShopCalendar(self::TZ, self::week($opening), $closures, BookingSettings::fromArray($settings + [
            'min_lead_time_minutes' => 0,
            'slot_interval_minutes' => 15,
            'booking_horizon_days' => 365,
        ]), array_map(fn (array $c): array => [$c[0], $c[1], TimeRange::fromStrings($c[2], $c[3])], $partialClosures));
    }

    /**
     * @param  array<int, list<array{0: string, 1: string}>>  $working  empty = inherits the opening hours
     * @param  list<array{0: string, 1: string}>  $timeOff  UTC pairs
     * @param  list<array{0: string, 1: string}>  $appointments  UTC blocked pairs (start = blocked start)
     */
    public static function staff(int $id = 1, array $working = [], array $timeOff = [], array $appointments = [], int $sortOrder = 0): StaffCalendar
    {
        $busy = [];

        foreach ($appointments as $k => [$start, $end]) {
            $busy[] = new BusyAppointment($id * 1000 + $k, $id, self::utc($start), self::interval($start, $end));
        }

        return new StaffCalendar($id, $sortOrder, self::week($working), self::set($timeOff), $busy);
    }

    /**
     * @param  array<int, list<array{0: string, 1: string}>>  $days
     */
    public static function week(array $days): WeeklySchedule
    {
        return WeeklySchedule::fromArray(array_map(
            fn (array $ranges): array => array_map(fn (array $r): array => ['start' => $r[0], 'end' => $r[1]], $ranges),
            $days,
        ));
    }

    /**
     * Slot starts as local "H:i" strings.
     *
     * @param  list<Slot>  $slots
     * @return list<string>
     */
    public static function localStarts(array $slots): array
    {
        return array_map(fn (Slot $s): string => $s->startsAt->setTimezone(self::TZ)->format('H:i'), $slots);
    }

    /**
     * @param  list<Slot>  $slots
     * @return list<string>
     */
    public static function utcStarts(array $slots): array
    {
        return array_map(fn (Slot $s): string => $s->startsAt->format('H:i'), $slots);
    }
}
