<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentCancelled;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cancel an active appointment, by the customer (notice period enforced; a still-pending request can be
 * withdrawn until it starts) or by the shop.
 * Frees the slot immediately. CONTRACT — signature is fixed.
 */
final class CancelAppointment
{
    private readonly BookingGuard $guard;

    public function __construct(?BookingGuard $guard = null)
    {
        $this->guard = $guard ?? new BookingGuard;
    }

    /**
     * @throws BookingRuleViolation
     */
    public function handle(Appointment $appointment, ?User $actor, bool $byCustomer, ?string $reason = null): Appointment
    {
        $shop = Shop::query()->findOrFail($appointment->shop_id);
        $now = CarbonImmutable::now();

        $check = function () use ($appointment, $byCustomer, $shop, $now): void {
            $this->guard->assertActive($appointment);

            if ($byCustomer) {
                // A request the shop has not confirmed yet can be withdrawn until it starts (docs/04 §5).
                $noticeHours = $appointment->status === AppointmentStatus::Pending ? 0 : $shop->booking_settings->cancellationNoticeHours;
                $this->guard->assertNoticePeriod($appointment->starts_at, $noticeHours, $now);
            }
        };

        $check();

        app(CurrentShop::class)->runAs($shop, fn () => DB::transaction(function () use ($appointment, $actor, $byCustomer, $reason, $check): void {
            $this->guard->lockCustomer($appointment->customer_id);
            $this->guard->lockAppointment($appointment);
            $check();

            $from = $appointment->status;
            $to = $byCustomer ? AppointmentStatus::CancelledByCustomer : AppointmentStatus::CancelledByShop;

            $appointment->forceFill([
                'status' => $to,
                'cancellation_reason' => BookingGuard::clean($reason, 255),
            ])->save();

            $this->guard->recordHistory($appointment, $from, $to, $actor, $reason);
        }));

        AppointmentCancelled::dispatch($appointment);

        return $appointment;
    }
}
