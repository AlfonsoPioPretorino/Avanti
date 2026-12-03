<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Actions\Booking\CreateAppointment;
use App\Actions\Booking\RescheduleAppointment;
use App\Domain\Booking\Availability;
use App\Domain\Booking\AvailabilityConflict;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Enums\AppointmentSource;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Shop-side booking flow shared by the calendar (drag & drop, detail panel) and the manual booking
 * form (docs/01-PRODUCT-SPEC.md §4.7, docs/04-BOOKING-ENGINE.md §4):
 *
 * 1. list the conflicts of the exact interval (Availability::conflictsFor, manual rules);
 * 2. if there are any and the user has not confirmed them → stop and show them;
 * 3. an overlap additionally needs an explicit double-booking confirmation, which the CALLER may only
 *    pass after Gate::allows('doubleBook', $shop);
 * 4. call the booking action (which re-checks everything under lock) and map its exceptions.
 *
 * Authorisation (create / update / reassign / doubleBook) is the caller's job.
 */
final class ShopBooking
{
    public function __construct(
        private readonly Availability $availability,
        private readonly CreateAppointment $createAppointment,
        private readonly RescheduleAppointment $rescheduleAppointment,
    ) {}

    /**
     * @param  Closure(): Customer  $customer  resolved only once the booking really goes ahead (e.g. creates a
     *                                         guest), inside the same transaction as the appointment
     */
    public function create(
        Service $service,
        ShopMember $member,
        CarbonImmutable $startsAt,
        Closure $customer,
        User $actor,
        ?string $customerNote,
        ?string $internalNote,
        bool $confirmed,
        bool $allowDoubleBooking,
    ): BookingOutcome {
        $conflicts = $this->availability->conflictsFor(
            $member,
            $startsAt->subMinutes($service->buffer_before_minutes),
            $startsAt->addMinutes($service->duration_minutes + $service->buffer_after_minutes),
            online: false,
        );

        if ($this->mustStop($conflicts, $confirmed, $allowDoubleBooking)) {
            return BookingOutcome::conflicts($conflicts);
        }

        try {
            $appointment = DB::transaction(fn (): Appointment => $this->createAppointment->handle(
                $service,
                $customer(),
                $startsAt,
                $member,
                AppointmentSource::Manual,
                $actor,
                $customerNote,
                $internalNote,
                overrideAvailability: $conflicts !== [],
                allowDoubleBooking: in_array(AvailabilityConflict::Overlap, $conflicts, true),
            ));
        } catch (SlotNoLongerAvailable|BookingRuleViolation $exception) {
            return BookingOutcome::fromException($exception);
        }

        return BookingOutcome::ok($appointment);
    }

    /**
     * Move / resize / reassign. Buffers are kept from the appointment itself (blocked vs service time).
     *
     * @param  ShopMember|null  $member  null = keep the current member
     * @param  int|null  $durationMinutes  null = keep
     */
    public function reschedule(
        Appointment $appointment,
        CarbonImmutable $startsAt,
        ?ShopMember $member,
        ?int $durationMinutes,
        User $actor,
        bool $confirmed,
        bool $allowDoubleBooking,
    ): BookingOutcome {
        $target = $member ?? $appointment->member;
        $duration = $durationMinutes ?? $appointment->duration_minutes;
        $bufferBefore = (int) $appointment->blocked_starts_at->diffInMinutes($appointment->starts_at, true);
        $bufferAfter = (int) $appointment->ends_at->diffInMinutes($appointment->blocked_ends_at, true);

        $conflicts = $this->availability->conflictsFor(
            $target,
            $startsAt->subMinutes($bufferBefore),
            $startsAt->addMinutes($duration + $bufferAfter),
            online: false,
            ignoreAppointmentId: $appointment->id,
        );

        if ($this->mustStop($conflicts, $confirmed, $allowDoubleBooking)) {
            return BookingOutcome::conflicts($conflicts);
        }

        try {
            $appointment = $this->rescheduleAppointment->handle(
                $appointment,
                $startsAt,
                $member !== null && $member->id !== $appointment->shop_member_id ? $member : null,
                $actor,
                byCustomer: false,
                durationMinutes: $durationMinutes !== null && $durationMinutes !== $appointment->duration_minutes ? $durationMinutes : null,
                overrideAvailability: $conflicts !== [],
                allowDoubleBooking: in_array(AvailabilityConflict::Overlap, $conflicts, true),
            );
        } catch (SlotNoLongerAvailable|BookingRuleViolation $exception) {
            return BookingOutcome::fromException($exception);
        }

        return BookingOutcome::ok($appointment);
    }

    /**
     * @param  list<AvailabilityConflict>  $conflicts
     */
    private function mustStop(array $conflicts, bool $confirmed, bool $allowDoubleBooking): bool
    {
        if ($conflicts === []) {
            return false;
        }

        return ! $confirmed || (in_array(AvailabilityConflict::Overlap, $conflicts, true) && ! $allowDoubleBooking);
    }
}
