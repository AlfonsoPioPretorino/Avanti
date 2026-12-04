<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Notifications\AppointmentNotifier;
use App\Events\AppointmentBooked;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentRescheduled;
use App\Events\AppointmentStatusChanged;
use Closure;
use Throwable;

/**
 * Turns the booking events (dispatched after commit) into queued e-mails, see AppointmentNotifier for
 * the rules. Registered by event discovery (handle* methods). It only resolves recipients and queues:
 * a failure here is reported but never bubbles up into the request that changed the appointment.
 */
final class SendAppointmentNotifications
{
    public function __construct(private readonly AppointmentNotifier $notifier) {}

    public function handleBooked(AppointmentBooked $event): void
    {
        $this->safely(fn () => $this->notifier->booked($event->appointment));
    }

    public function handleStatusChanged(AppointmentStatusChanged $event): void
    {
        $this->safely(fn () => $this->notifier->statusChanged($event->appointment, $event->from));
    }

    public function handleRescheduled(AppointmentRescheduled $event): void
    {
        $this->safely(fn () => $this->notifier->rescheduled($event->appointment, $event->previousStartsAt, $event->previousMemberId, $event->byCustomer));
    }

    public function handleCancelled(AppointmentCancelled $event): void
    {
        $this->safely(fn () => $this->notifier->cancelled($event->appointment));
    }

    private function safely(Closure $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
