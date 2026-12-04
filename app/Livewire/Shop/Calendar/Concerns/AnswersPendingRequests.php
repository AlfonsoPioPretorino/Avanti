<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Calendar\Concerns;

use App\Actions\Booking\CancelAppointment;
use App\Actions\Booking\ChangeAppointmentStatus;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Calendar\BookingOutcome;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Quick answers to online requests (banner and "Richieste da confermare" page): confirm or reject
 * (= cancelled by the shop) one request, confirm or reject several. Every appointment is re-loaded inside the
 * shop by ulid (another shop's ulid is a 404), authorised with AppointmentPolicy::update and changed
 * only through the booking actions; only still-pending requests are answered.
 */
trait AnswersPendingRequests
{
    use LoadsShopAppointments;

    /** Confirm one request; toast with the outcome. */
    public function confirm(string $ulid, ChangeAppointmentStatus $action): void
    {
        $appointment = $this->findAppointment($ulid);
        Gate::authorize('update', $appointment);

        $error = $this->confirmAppointment($appointment, $action);

        if ($error !== null) {
            $this->dispatch('toast', type: 'error', message: $error);

            return;
        }

        $this->dispatch('toast', type: 'success', message: __('requests.toast.confirmed', ['customer' => $appointment->customer->full_name ?? '']));
        $this->dispatch('calendar-refresh');
    }

    /** Reject one request (cancelled by the shop, optional reason sent to the customer). */
    protected function rejectAppointment(string $ulid, ?string $reason, CancelAppointment $action): bool
    {
        $appointment = $this->findAppointment($ulid);
        Gate::authorize('update', $appointment);

        if ($appointment->status !== AppointmentStatus::Pending) {
            $this->dispatch('toast', type: 'error', message: __('requests.errors.already_answered'));

            return false;
        }

        try {
            $action->handle($appointment, $this->user(), byCustomer: false, reason: $reason);
        } catch (BookingRuleViolation $exception) {
            $this->dispatch('toast', type: 'error', message: (string) BookingOutcome::fromException($exception)->message);

            return false;
        }

        $this->dispatch('toast', type: 'success', message: __('requests.toast.rejected', ['customer' => $appointment->customer->full_name ?? '']));
        $this->dispatch('calendar-refresh');

        return true;
    }

    /**
     * Confirm each ulid on its own (lookup in the shop + policy + action); one toast with the totals.
     *
     * @param  list<string>  $ulids
     */
    protected function confirmAppointments(array $ulids, ChangeAppointmentStatus $action): void
    {
        $confirmed = 0;
        $failed = 0;

        foreach (array_unique($ulids) as $ulid) {
            $appointment = Appointment::query()
                ->where('appointments.shop_id', $this->shop->id)
                ->where('ulid', $ulid)
                ->first();

            if ($appointment === null || Gate::denies('update', $appointment) || $this->confirmAppointment($appointment, $action) !== null) {
                $failed++;

                continue;
            }

            $confirmed++;
        }

        if ($failed === 0) {
            $this->dispatch('toast', type: 'success', message: trans_choice('requests.toast.bulk_confirmed', $confirmed, ['count' => $confirmed]));
        } else {
            $this->dispatch('toast', type: $confirmed > 0 ? 'info' : 'error', message: trim(
                ($confirmed > 0 ? trans_choice('requests.toast.bulk_confirmed', $confirmed, ['count' => $confirmed]).' ' : '')
                .trans_choice('requests.toast.bulk_failed', $failed, ['count' => $failed])
            ));
        }

        if ($confirmed > 0) {
            $this->dispatch('calendar-refresh');
        }
    }

    /**
     * Reject each ulid on its own (lookup in the shop + policy + still pending + action), all with the
     * same optional reason; one toast with the totals.
     *
     * @param  list<string>  $ulids
     */
    protected function rejectAppointments(array $ulids, ?string $reason, CancelAppointment $action): void
    {
        $rejected = 0;
        $failed = 0;

        foreach (array_unique($ulids) as $ulid) {
            $appointment = Appointment::query()
                ->where('appointments.shop_id', $this->shop->id)
                ->where('ulid', $ulid)
                ->first();

            if ($appointment === null || Gate::denies('update', $appointment) || $appointment->status !== AppointmentStatus::Pending) {
                $failed++;

                continue;
            }

            try {
                $action->handle($appointment, $this->user(), byCustomer: false, reason: $reason);
            } catch (BookingRuleViolation) {
                $failed++;

                continue;
            }

            $rejected++;
        }

        if ($failed === 0) {
            $this->dispatch('toast', type: 'success', message: trans_choice('requests.toast.bulk_rejected', $rejected, ['count' => $rejected]));
        } else {
            $this->dispatch('toast', type: $rejected > 0 ? 'info' : 'error', message: trim(
                ($rejected > 0 ? trans_choice('requests.toast.bulk_rejected', $rejected, ['count' => $rejected]).' ' : '')
                .trans_choice('requests.toast.bulk_reject_failed', $failed, ['count' => $failed])
            ));
        }

        if ($rejected > 0) {
            $this->dispatch('calendar-refresh');
        }
    }

    /**
     * Which of $requests the current user may answer (AppointmentPolicy::update), keyed by ulid. The policy
     * only depends on the appointment's member, so it runs once per member rather than once per row.
     *
     * @param  Collection<int, Appointment>  $requests
     * @return array<string, bool>
     */
    protected function answerable(Collection $requests): array
    {
        $byMember = [];
        $result = [];

        foreach ($requests as $request) {
            $result[$request->ulid] = $byMember[$request->shop_member_id] ??= Gate::allows('update', $request);
        }

        return $result;
    }

    /** Null on success, otherwise the error message. */
    private function confirmAppointment(Appointment $appointment, ChangeAppointmentStatus $action): ?string
    {
        if ($appointment->status !== AppointmentStatus::Pending) {
            return __('requests.errors.already_answered');
        }

        try {
            $action->handle($appointment, AppointmentStatus::Confirmed, $this->user());
        } catch (BookingRuleViolation $exception) {
            return (string) BookingOutcome::fromException($exception)->message;
        }

        return null;
    }
}
