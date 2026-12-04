<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Actions\Scheduler\SendAppointmentReminders;
use App\Domain\Booking\AvailabilityLoader;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\ConflictChecker;
use App\Domain\Booking\ServiceTiming;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Domain\Tenancy\CurrentShop;
use App\Events\AppointmentRescheduled;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Move (and, for the shop, resize / reassign) an active appointment: same algorithm as creation,
 * excluding the appointment itself from the busy intervals. Writes a history row with old/new start
 * (and old/new member when reassigned).
 * CONTRACT — signature is fixed.
 *
 * Keeps the appointment's own buffers (blocked_* minus service time), not the service's current ones.
 * Customer (`$byCustomer`): online rules (lead time, horizon, opening hours, member eligible for the
 * service), only while now <= starts_at − cancellation_notice_hours, no resize, no overrides.
 */
final class RescheduleAppointment
{
    public const int MIN_DURATION = 5;

    public const int MAX_DURATION = 480;

    private readonly AvailabilityLoader $loader;

    private readonly ConflictChecker $checker;

    private readonly BookingGuard $guard;

    public function __construct(?AvailabilityLoader $loader = null, ?ConflictChecker $checker = null, ?BookingGuard $guard = null)
    {
        $this->loader = $loader ?? new AvailabilityLoader;
        $this->checker = $checker ?? new ConflictChecker;
        $this->guard = $guard ?? new BookingGuard;
    }

    /**
     * @param  ShopMember|null  $member  null = keep the current member
     * @param  int|null  $durationMinutes  shop only (calendar resize); null = keep
     * @param  bool  $byCustomer  enforces the cancellation notice and online rules
     *
     * @throws SlotNoLongerAvailable
     * @throws BookingRuleViolation
     */
    public function handle(
        Appointment $appointment,
        CarbonImmutable $startsAt,
        ?ShopMember $member,
        ?User $actor,
        bool $byCustomer = false,
        ?int $durationMinutes = null,
        bool $overrideAvailability = false,
        bool $allowDoubleBooking = false,
    ): Appointment {
        if ($byCustomer) {
            [$overrideAvailability, $allowDoubleBooking] = [false, false];
        }

        if ($member !== null && $member->shop_id !== $appointment->shop_id) {
            throw new BookingRuleViolation(BookingRuleViolation::WRONG_SHOP);
        }

        if ($durationMinutes !== null && ($byCustomer || ! self::isValidDuration($durationMinutes))) {
            throw new BookingRuleViolation(BookingRuleViolation::INVALID_DURATION);
        }

        $shop = Shop::query()->findOrFail($appointment->shop_id);
        $now = CarbonImmutable::now();
        $startsAt = $startsAt->utc();
        $previousStartsAt = $appointment->starts_at;
        $previousMemberId = $appointment->shop_member_id;

        $this->guard->assertActive($appointment);

        if ($byCustomer) {
            $this->guard->assertNoticePeriod($appointment->starts_at, $shop->booking_settings->cancellationNoticeHours, $now);
        }

        app(CurrentShop::class)->runAs($shop, fn () => DB::transaction(function () use (
            $appointment, $shop, $member, $startsAt, $durationMinutes, $byCustomer, $overrideAvailability, $allowDoubleBooking, $actor, $now, &$previousStartsAt, &$previousMemberId,
        ): void {
            $memberId = (int) ($member->id ?? $appointment->shop_member_id);

            $this->guard->lockCustomer($appointment->customer_id);
            $this->guard->lockMember($shop->id, $memberId, $byCustomer ? $appointment->service_id : null);
            $this->guard->lockAppointment($appointment);

            // Re-validate with the locked (fresh) row.
            $this->guard->assertActive($appointment);

            if ($byCustomer) {
                $this->guard->assertNoticePeriod($appointment->starts_at, $shop->booking_settings->cancellationNoticeHours, $now);
            }

            [$previousStartsAt, $previousMemberId] = [$appointment->starts_at, $appointment->shop_member_id];

            $own = ServiceTiming::ofAppointment($appointment);
            $timing = new ServiceTiming($durationMinutes ?? $own->durationMinutes, $own->bufferBeforeMinutes, $own->bufferAfterMinutes);
            $blocked = $timing->blockedFor($startsAt);

            $data = $this->loader->forMember($shop, $memberId, $blocked, ignoreAppointmentId: $appointment->id);
            $staff = $data->member($memberId);
            $conflicts = $staff === null ? [] : $this->checker->check($data->shop, $staff, $blocked, $startsAt, $byCustomer, $now);
            $blocking = $this->guard->blocking($conflicts, $byCustomer, $overrideAvailability, $allowDoubleBooking);

            if ($blocking !== []) {
                throw new SlotNoLongerAvailable($blocking);
            }

            $appointment->forceFill([
                'shop_member_id' => $memberId,
                'starts_at' => $startsAt,
                'ends_at' => $timing->serviceEnd($startsAt),
                'blocked_starts_at' => $blocked->start,
                'blocked_ends_at' => $blocked->end,
                'duration_minutes' => $timing->durationMinutes,
                // A new start time gets its own 24 h reminder, unless it is already inside the window.
                'reminder_sent_at' => $startsAt->equalTo($previousStartsAt)
                    ? $appointment->reminder_sent_at
                    : SendAppointmentReminders::noLongerDue($startsAt, $now),
            ])->save();

            $reassigned = $memberId !== (int) $previousMemberId;
            $this->guard->recordHistory(
                $appointment, $appointment->status, $appointment->status, $actor, null, $previousStartsAt, $startsAt,
                $reassigned ? (int) $previousMemberId : null,
                $reassigned ? $memberId : null,
            );
        }));

        AppointmentRescheduled::dispatch($appointment, $previousStartsAt, $previousMemberId, $byCustomer);

        return $appointment;
    }

    public static function isValidDuration(int $minutes): bool
    {
        return $minutes >= self::MIN_DURATION && $minutes <= self::MAX_DURATION && $minutes % 5 === 0;
    }
}
