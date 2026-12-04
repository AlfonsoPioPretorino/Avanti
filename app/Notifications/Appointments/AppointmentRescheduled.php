<?php

declare(strict_types=1);

namespace App\Notifications\Appointments;

use App\Enums\NotificationAudience;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * `appointment.rescheduled`, sent to the other party: moved by the customer → shop, by the shop →
 * customer. Shows the old and the new shop-local time; the customer copy has the updated .ics (same
 * UID, so calendar apps move the event).
 *
 * The new start is a snapshot: if the appointment is moved again before the worker sends this, the
 * mail is dropped (the later change has its own notification).
 */
class AppointmentRescheduled extends AppointmentNotification
{
    public string $previousStartsAt;

    public string $startsAt;

    public bool $memberChanged;

    public function __construct(
        Appointment $appointment,
        NotificationAudience $audience,
        CarbonImmutable $previousStartsAt,
        int $previousMemberId,
    ) {
        parent::__construct($appointment, $audience);

        $this->previousStartsAt = $previousStartsAt->utc()->toIso8601String();
        $this->startsAt = $appointment->starts_at->utc()->toIso8601String();
        $this->memberChanged = $previousMemberId !== $appointment->shop_member_id;
    }

    protected function isStillRelevant(Appointment $appointment): bool
    {
        return $appointment->isActive()
            && $this->hasNotStarted($appointment)
            && $appointment->starts_at->equalTo(CarbonImmutable::parse($this->startsAt));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = AppointmentMailData::for($this->appointment);
        $shop = $data->shop->name;
        $previous = CarbonImmutable::parse($this->previousStartsAt);

        if ($this->audience === NotificationAudience::Shop) {
            return $this->shopMail($data, $notifiable, __('notifications.shop.rescheduled.subject', ['customer' => $data->customerName(), 'short' => $data->short()]), $previous)
                ->line(__('notifications.shop.rescheduled.intro', ['customer' => $data->customerName(), 'service' => $this->appointment->service_name, 'when' => $data->when()]))
                ->action(__('notifications.shop.open_calendar'), $data->calendarUrl());
        }

        $mail = $this->customerMail($data, __('notifications.customer.rescheduled.subject', ['shop' => $shop]), $previous)
            ->line(__('notifications.customer.rescheduled.intro', ['shop' => $shop, 'when' => $data->when()]));

        if ($this->memberChanged && $data->staffName !== null) {
            $mail->line(__('notifications.customer.rescheduled.staff_changed', ['staff' => $data->staffName]));
        }

        return $this->attachIcs($this->customerAction($mail, $data), $data)
            ->line(__('notifications.customer.ics_attached'))
            ->line(__('notifications.customer.rescheduled.contact', ['shop' => $shop]));
    }
}
