<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Domain\Booking\AvailabilityConflict;
use App\Domain\Booking\BookingRuleViolation;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentStatusChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Shared pieces of the booking actions: row locks (ALWAYS in the order customer → member →
 * appointment, so concurrent actions never deadlock), rule checks and history rows.
 * Must be called inside DB::transaction().
 *
 * @internal used by App\Actions\Booking\* only
 */
final class BookingGuard
{
    public function lockCustomer(int $customerId): void
    {
        DB::table('customers')->where('id', $customerId)->lockForUpdate()->first(['id']);
    }

    /**
     * Locks the member row (serialises bookings for that member) and checks it can take the booking:
     * active, and for online bookings also bookable and assigned to the service.
     *
     * @throws BookingRuleViolation STAFF_NOT_ELIGIBLE
     */
    public function lockMember(int $shopId, int $memberId, ?int $onlineServiceId): void
    {
        $row = DB::table('shop_members')
            ->where('id', $memberId)
            ->where('shop_id', $shopId)
            ->lockForUpdate()
            ->first(['id', 'is_active', 'is_bookable']);

        if ($row === null || ! (bool) $row->is_active) {
            throw new BookingRuleViolation(BookingRuleViolation::STAFF_NOT_ELIGIBLE);
        }

        if ($onlineServiceId !== null && (! (bool) $row->is_bookable || ! $this->performsService($shopId, $memberId, $onlineServiceId))) {
            throw new BookingRuleViolation(BookingRuleViolation::STAFF_NOT_ELIGIBLE);
        }
    }

    /**
     * Locks the appointment row and refreshes $appointment with the locked values.
     */
    public function lockAppointment(Appointment $appointment): void
    {
        $fresh = Appointment::query()->withoutGlobalScopes()->whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
        $appointment->setRawAttributes($fresh->getAttributes(), true);
    }

    public function performsService(int $shopId, int $memberId, int $serviceId): bool
    {
        return DB::table('staff_service')
            ->where('shop_id', $shopId)
            ->where('shop_member_id', $memberId)
            ->where('service_id', $serviceId)
            ->exists();
    }

    /**
     * Which conflicts stop the booking. Online: all. Manual: no lead time / horizon / opening hours
     * (never computed); `$override` skips past, closure, working hours and time off; Overlap is only
     * skipped with `$allowDoubleBooking`; SpansMidnight is never skipped.
     *
     * @param  list<AvailabilityConflict>  $conflicts
     * @return list<AvailabilityConflict>
     */
    public function blocking(array $conflicts, bool $online, bool $override, bool $allowDoubleBooking): array
    {
        if ($online) {
            return $conflicts;
        }

        $skippable = $override
            ? [AvailabilityConflict::Past, AvailabilityConflict::Closure, AvailabilityConflict::OutsideWorkingHours, AvailabilityConflict::TimeOff, AvailabilityConflict::OutsideOpeningHours]
            : [];

        if ($allowDoubleBooking) {
            $skippable[] = AvailabilityConflict::Overlap;
        }

        return array_values(array_filter($conflicts, fn (AvailabilityConflict $c): bool => ! in_array($c, $skippable, true)));
    }

    /**
     * Customer changes are allowed while now <= starts_at − cancellation_notice_hours.
     *
     * @throws BookingRuleViolation NOTICE_PERIOD_PASSED
     */
    public function assertNoticePeriod(CarbonImmutable $startsAt, int $noticeHours, CarbonImmutable $now): void
    {
        if ($now->greaterThan($startsAt->subHours($noticeHours))) {
            throw new BookingRuleViolation(BookingRuleViolation::NOTICE_PERIOD_PASSED);
        }
    }

    /**
     * @throws BookingRuleViolation NOT_ACTIVE
     */
    public function assertActive(Appointment $appointment): void
    {
        if (! $appointment->isActive()) {
            throw new BookingRuleViolation(BookingRuleViolation::NOT_ACTIVE);
        }
    }

    public function recordHistory(
        Appointment $appointment,
        ?AppointmentStatus $from,
        AppointmentStatus $to,
        ?User $actor,
        ?string $reason = null,
        ?CarbonImmutable $oldStartsAt = null,
        ?CarbonImmutable $newStartsAt = null,
        ?int $oldMemberId = null,
        ?int $newMemberId = null,
    ): AppointmentStatusChange {
        $change = new AppointmentStatusChange;
        $change->forceFill([
            'shop_id' => $appointment->shop_id,
            'appointment_id' => $appointment->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by_user_id' => $actor?->id,
            'reason' => self::clean($reason, 255),
            'old_starts_at' => $oldStartsAt?->utc(),
            'new_starts_at' => $newStartsAt?->utc(),
            'old_shop_member_id' => $oldMemberId,
            'new_shop_member_id' => $newMemberId,
        ])->save();

        return $change;
    }

    public static function clean(?string $text, ?int $max = null): ?string
    {
        $text = $text === null ? null : trim($text);

        if ($text === null || $text === '') {
            return null;
        }

        return $max !== null ? mb_substr($text, 0, $max) : $text;
    }
}
