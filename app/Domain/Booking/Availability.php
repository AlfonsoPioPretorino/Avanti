<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Hours\WeeklySchedule;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;

/**
 * Entry point of the booking engine for UIs and actions (docs/04-BOOKING-ENGINE.md).
 * CONTRACT — signatures are fixed (used by the calendar and booking UIs).
 *
 * Read-only: no locks. Actions re-check inside their transaction (App\Actions\Booking\*).
 */
final class Availability
{
    private readonly AvailabilityLoader $loader;

    private readonly SlotFinder $finder;

    private readonly ConflictChecker $checker;

    public function __construct(?AvailabilityLoader $loader = null, ?SlotFinder $finder = null, ?ConflictChecker $checker = null)
    {
        $this->loader = $loader ?? new AvailabilityLoader;
        $this->finder = $finder ?? new SlotFinder;
        $this->checker = $checker ?? new ConflictChecker;
    }

    /**
     * Bookable online slots for one shop-local day ("Y-m-d"), for a member or "anyone" (null).
     * Applies opening ∩ working hours, closures, time off, active appointments, lead time, horizon.
     * Empty for inactive/deleted services, members not eligible for the service and other shops' rows.
     * `$ignoreAppointmentId` treats that appointment as free (a customer rescheduling their own booking)
     * and sizes the slots with its own duration and buffers, as RescheduleAppointment does.
     *
     * @return list<Slot>
     */
    public function slotsForDay(Shop $shop, Service $service, ?ShopMember $member, string $date, ?CarbonImmutable $now = null, ?int $ignoreAppointmentId = null): array
    {
        $now ??= CarbonImmutable::now();
        ShopCalendar::parseDate($date);

        if (! $this->canBookOnline($shop, $service, $member)
            || ! $this->finder->isBookableDate($this->bareCalendar($shop), $date, $now)) {
            return [];
        }

        $data = $this->loader->forService($shop, $service, $member, $date, $date, $ignoreAppointmentId);

        return $this->finder->find($data->shop, $data->staff, $this->timing($service, $ignoreAppointmentId), $date, $now);
    }

    /**
     * Light check for a calendar strip: local date "Y-m-d" => has at least one slot.
     * Loads the whole range once (≤ 5 queries).
     *
     * @return array<string, bool>
     */
    public function daysWithAvailability(Shop $shop, Service $service, ?ShopMember $member, string $fromDate, int $days, ?CarbonImmutable $now = null, ?int $ignoreAppointmentId = null): array
    {
        $now ??= CarbonImmutable::now();
        ShopCalendar::parseDate($fromDate);

        $result = [];
        for ($i = 0; $i < $days; $i++) {
            $result[ShopCalendar::addDays($fromDate, $i)] = false;
        }

        $bare = $this->bareCalendar($shop);
        $bookable = array_values(array_filter(array_keys($result), fn (string $date): bool => $this->finder->isBookableDate($bare, $date, $now)));

        if ($bookable === [] || ! $this->canBookOnline($shop, $service, $member)) {
            return $result;
        }

        $data = $this->loader->forService($shop, $service, $member, $bookable[0], $bookable[count($bookable) - 1], $ignoreAppointmentId);
        $timing = $this->timing($service, $ignoreAppointmentId);

        foreach ($bookable as $date) {
            $result[$date] = $this->finder->find($data->shop, $data->staff, $timing, $date, $now) !== [];
        }

        return $result;
    }

    /**
     * Every rule a concrete blocked interval [$blockedStart, $blockedEnd) (UTC, buffers included)
     * breaks for this member. Empty = fits. `$online` adds lead time / horizon and the opening-hours
     * intersection; manual checks use the member's working hours only. `$ignoreAppointmentId`
     * excludes the appointment being rescheduled from the busy intervals.
     *
     * Past / lead time / horizon are measured from $blockedStart here (no service start is known);
     * the actions use the real service start.
     *
     * @return list<AvailabilityConflict>
     */
    public function conflictsFor(
        ShopMember $member,
        CarbonImmutable $blockedStart,
        CarbonImmutable $blockedEnd,
        bool $online,
        ?int $ignoreAppointmentId = null,
        ?CarbonImmutable $now = null,
    ): array {
        return $this->conflictsForBooking($member, $blockedStart, new Interval($blockedStart, $blockedEnd), $online, $ignoreAppointmentId, $now);
    }

    /**
     * Same as conflictsFor() with the real service start (Past / LeadTime / BeyondHorizon use it).
     *
     * @return list<AvailabilityConflict>
     */
    public function conflictsForBooking(
        ShopMember $member,
        CarbonImmutable $startsAt,
        Interval $blocked,
        bool $online,
        ?int $ignoreAppointmentId = null,
        ?CarbonImmutable $now = null,
    ): array {
        $shop = Shop::withTrashed()->findOrFail($member->shop_id);
        $data = $this->loader->forMember($shop, $member, $blocked, $ignoreAppointmentId);

        return $this->checker->check($data->shop, $data->staff[0] ?? $this->emptyStaff($member), $blocked, $startsAt, $online, $now ?? CarbonImmutable::now());
    }

    private function canBookOnline(Shop $shop, Service $service, ?ShopMember $member): bool
    {
        return $service->shop_id === $shop->id
            && $service->is_active
            && ! $service->trashed()
            && ($member === null || $member->shop_id === $shop->id);
    }

    /** Calendar without hours, for date arithmetic only (no queries). */
    private function bareCalendar(Shop $shop): ShopCalendar
    {
        return new ShopCalendar($shop->timezone, WeeklySchedule::empty(), [], $shop->booking_settings);
    }

    private function emptyStaff(ShopMember $member): StaffCalendar
    {
        return new StaffCalendar((int) $member->id, $member->sort_order, WeeklySchedule::empty());
    }

    /** A moved appointment keeps its own timing; a new booking uses the service's current one. */
    private function timing(Service $service, ?int $movingAppointmentId): ServiceTiming
    {
        $moving = $movingAppointmentId === null
            ? null
            : Appointment::query()->withoutGlobalScopes()->where('shop_id', $service->shop_id)->find($movingAppointmentId);

        return $moving !== null ? ServiceTiming::ofAppointment($moving) : ServiceTiming::fromService($service);
    }
}
