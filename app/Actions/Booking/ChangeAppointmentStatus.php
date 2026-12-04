<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Actions\Scheduler\SendAppointmentReminders;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentStatusChanged;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Confirm / complete / no-show / no-show → completed (docs/04-BOOKING-ENGINE.md §6). Cancellations
 * go through CancelAppointment. Maintains customers.no_show_count.
 * CONTRACT — signature is fixed.
 */
final class ChangeAppointmentStatus
{
    private readonly BookingGuard $guard;

    public function __construct(?BookingGuard $guard = null)
    {
        $this->guard = $guard ?? new BookingGuard;
    }

    /**
     * @throws BookingRuleViolation
     */
    public function handle(Appointment $appointment, AppointmentStatus $to, ?User $actor, ?string $reason = null): Appointment
    {
        if ($to->isCancelled()) {
            throw new BookingRuleViolation(BookingRuleViolation::INVALID_TRANSITION, 'Use CancelAppointment to cancel.');
        }

        $now = CarbonImmutable::now();
        $check = function () use ($appointment, $to, $now): void {
            if (! $appointment->status->canTransitionTo($to)) {
                throw new BookingRuleViolation(BookingRuleViolation::INVALID_TRANSITION);
            }

            if ($to->requiresStarted() && $now->lessThan($appointment->starts_at)) {
                throw new BookingRuleViolation(BookingRuleViolation::NOT_STARTED_YET);
            }
        };

        $check();

        $shop = Shop::query()->findOrFail($appointment->shop_id);
        $from = $appointment->status;

        app(CurrentShop::class)->runAs($shop, fn () => DB::transaction(function () use ($appointment, $to, $actor, $reason, $check, $now, &$from): void {
            $this->guard->lockCustomer($appointment->customer_id);
            $this->guard->lockAppointment($appointment);
            $check();

            $from = $appointment->status;
            $appointment->forceFill(['status' => $to]);

            // A late confirmation e-mail already carries the details: no 24 h reminder after it.
            if ($from === AppointmentStatus::Pending && $to === AppointmentStatus::Confirmed) {
                $appointment->forceFill(['reminder_sent_at' => SendAppointmentReminders::noLongerDue($appointment->starts_at, $now)]);
            }

            $appointment->save();

            if ($to === AppointmentStatus::NoShow) {
                DB::table('customers')->where('id', $appointment->customer_id)->increment('no_show_count');
            } elseif ($from === AppointmentStatus::NoShow) {
                DB::table('customers')->where('id', $appointment->customer_id)->where('no_show_count', '>', 0)->decrement('no_show_count');
            }

            $this->guard->recordHistory($appointment, $from, $to, $actor, $reason);
        }));

        AppointmentStatusChanged::dispatch($appointment, $from);

        return $appointment;
    }
}
