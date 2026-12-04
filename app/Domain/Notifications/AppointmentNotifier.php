<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\NotificationAudience;
use App\Models\Appointment;
use App\Notifications\Appointments\AppointmentCancelled;
use App\Notifications\Appointments\AppointmentConfirmed;
use App\Notifications\Appointments\AppointmentNotification;
use App\Notifications\Appointments\AppointmentPending;
use App\Notifications\Appointments\AppointmentRescheduled;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * Which appointment e-mail goes to whom (docs/01-PRODUCT-SPEC.md §4.8). Called by the
 * SendAppointmentNotifications listener after the booking transaction commits.
 *
 * - Booked online: confirmed → customer + shop; pending → customer ("in attesa") + shop ("da confermare").
 * - Booked manually by the shop: customer only (when reachable by e-mail), never the shop.
 * - Pending → confirmed: customer. Other status changes (completed, no-show): nothing.
 * - Rescheduled: the other party (by customer → shop, by shop → customer); a pure resize (same start,
 *   same member) sends nothing.
 * - Cancelled: the other party (cancelled_by_customer → shop, cancelled_by_shop → customer).
 * - Nothing is sent for appointments that have already started (records fixed afterwards by the shop).
 */
final class AppointmentNotifier
{
    public function booked(Appointment $appointment): void
    {
        if (! $this->upcoming($appointment)) {
            return;
        }

        $toShop = $appointment->source === AppointmentSource::Online;

        match ($appointment->status) {
            AppointmentStatus::Confirmed => $this->send($appointment, $toShop, fn (NotificationAudience $to) => new AppointmentConfirmed($appointment, $to)),
            AppointmentStatus::Pending => $this->send($appointment, $toShop, fn (NotificationAudience $to) => new AppointmentPending($appointment, $to)),
            default => null,
        };
    }

    public function statusChanged(Appointment $appointment, AppointmentStatus $from): void
    {
        if ($from === AppointmentStatus::Pending && $appointment->status === AppointmentStatus::Confirmed && $this->upcoming($appointment)) {
            $this->toCustomer($appointment, new AppointmentConfirmed($appointment, NotificationAudience::Customer, afterApproval: true));
        }
    }

    public function rescheduled(Appointment $appointment, CarbonImmutable $previousStartsAt, int $previousMemberId, bool $byCustomer): void
    {
        $moved = ! $appointment->starts_at->equalTo($previousStartsAt) || $appointment->shop_member_id !== $previousMemberId;

        if (! $moved || ! $appointment->isActive() || ! $this->upcoming($appointment)) {
            return;
        }

        if ($byCustomer) {
            $this->toShop($appointment, new AppointmentRescheduled($appointment, NotificationAudience::Shop, $previousStartsAt, $previousMemberId));
        } else {
            $this->toCustomer($appointment, new AppointmentRescheduled($appointment, NotificationAudience::Customer, $previousStartsAt, $previousMemberId));
        }
    }

    public function cancelled(Appointment $appointment): void
    {
        if (! $this->upcoming($appointment)) {
            return;
        }

        match ($appointment->status) {
            AppointmentStatus::CancelledByCustomer => $this->toShop($appointment, new AppointmentCancelled($appointment, NotificationAudience::Shop)),
            AppointmentStatus::CancelledByShop => $this->toCustomer($appointment, new AppointmentCancelled($appointment, NotificationAudience::Customer)),
            default => null,
        };
    }

    /**
     * @param  callable(NotificationAudience): AppointmentNotification  $make
     */
    private function send(Appointment $appointment, bool $toShop, callable $make): void
    {
        $this->toCustomer($appointment, $make(NotificationAudience::Customer));

        if ($toShop) {
            $this->toShop($appointment, $make(NotificationAudience::Shop));
        }
    }

    private function toCustomer(Appointment $appointment, AppointmentNotification $notification): void
    {
        NotificationRecipients::customer($appointment)?->notify($notification);
    }

    private function toShop(Appointment $appointment, AppointmentNotification $notification): void
    {
        $recipients = NotificationRecipients::shop($appointment);

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $notification);
        }
    }

    private function upcoming(Appointment $appointment): bool
    {
        return $appointment->starts_at->greaterThan(CarbonImmutable::now());
    }
}
