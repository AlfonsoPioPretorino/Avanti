<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Actions\Booking\CreateAppointment;
use App\Actions\Booking\RescheduleAppointment;
use App\Domain\Booking\Availability;
use App\Domain\Booking\AvailabilityConflict;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\ServiceTiming;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Enums\AppointmentSource;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Throwable;

/**
 * Shop-side booking flow shared by the calendar (drag & drop, detail panel) and the manual booking
 * form (docs/01-PRODUCT-SPEC.md §4.7, docs/04-BOOKING-ENGINE.md §4):
 *
 * 1. list the conflicts of the exact interval (Availability::conflictsFor, manual rules);
 * 2. if there are any and the user has not confirmed them → stop and show them;
 * 3. an overlap additionally needs an explicit double-booking confirmation, which the CALLER may only
 *    pass after Gate::allows('doubleBook', [Appointment::class, $shop]); spanning midnight can never be overridden;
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
     *                                         guest); a guest created here is deleted again if the booking fails
     *
     * Never wrap CreateAppointment in an outer transaction: a plain read before its locks would fix the
     * InnoDB snapshot, and the overlap re-check under the member lock could miss a booking committed by
     * a concurrent request (double booking). See tests/Concurrency/BookingSnapshotTest.php.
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
        $conflicts = $this->availability->conflictsForBooking(
            $member,
            $startsAt,
            ServiceTiming::fromService($service)->blockedFor($startsAt),
            online: false,
        );

        if ($this->mustStop($conflicts, $confirmed, $allowDoubleBooking)) {
            return BookingOutcome::conflicts($conflicts);
        }

        $resolved = $customer();

        try {
            $appointment = $this->createAppointment->handle(
                $service,
                $resolved,
                $startsAt,
                $member,
                AppointmentSource::Manual,
                $actor,
                $customerNote,
                $internalNote,
                overrideAvailability: $conflicts !== [],
                allowDoubleBooking: in_array(AvailabilityConflict::Overlap, $conflicts, true),
            );
        } catch (SlotNoLongerAvailable $exception) {
            $this->forgetUnusedGuest($resolved);

            return $this->afterRace($exception, $conflicts);
        } catch (BookingRuleViolation $exception) {
            $this->forgetUnusedGuest($resolved);

            return BookingOutcome::fromException($exception);
        } catch (Throwable $exception) {
            $this->forgetUnusedGuest($resolved);

            throw $exception;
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
        $own = ServiceTiming::ofAppointment($appointment);

        $conflicts = $this->availability->conflictsForBooking(
            $target,
            $startsAt,
            (new ServiceTiming($duration, $own->bufferBeforeMinutes, $own->bufferAfterMinutes))->blockedFor($startsAt),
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
        } catch (SlotNoLongerAvailable $exception) {
            return $this->afterRace($exception, $conflicts);
        } catch (BookingRuleViolation $exception) {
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

        return ! $confirmed
            || in_array(AvailabilityConflict::SpansMidnight, $conflicts, true)
            || (in_array(AvailabilityConflict::Overlap, $conflicts, true) && ! $allowDoubleBooking);
    }

    /**
     * The action found conflicts that were not there a moment ago (e.g. a concurrent booking): show
     * them for a new explicit confirmation instead of failing, unless nothing new came up.
     *
     * @param  list<AvailabilityConflict>  $checked
     */
    private function afterRace(SlotNoLongerAvailable $exception, array $checked): BookingOutcome
    {
        $new = array_values(array_filter($exception->conflicts, fn (AvailabilityConflict $c): bool => ! in_array($c, $checked, true)));

        return $new === []
            ? BookingOutcome::fromException($exception)
            : BookingOutcome::conflicts([...$checked, ...$new]);
    }

    /** Data minimisation: a guest created just for a booking that failed is not kept. */
    private function forgetUnusedGuest(Customer $customer): void
    {
        if ($customer->wasRecentlyCreated && ! $customer->appointments()->withoutGlobalScopes()->exists()) {
            $customer->forceDelete();
        }
    }
}
