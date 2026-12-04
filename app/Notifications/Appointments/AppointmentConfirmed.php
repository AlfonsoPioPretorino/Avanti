<?php

declare(strict_types=1);

namespace App\Notifications\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationAudience;
use App\Models\Appointment;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * `appointment.confirmed`: a confirmed booking (online or manual) or a pending request the shop has
 * approved ($afterApproval). Customer copy has the .ics attached; shop copy links to the calendar.
 */
class AppointmentConfirmed extends AppointmentNotification
{
    public function __construct(
        Appointment $appointment,
        NotificationAudience $audience = NotificationAudience::Customer,
        public bool $afterApproval = false,
    ) {
        parent::__construct($appointment, $audience);
    }

    protected function isStillRelevant(Appointment $appointment): bool
    {
        return $appointment->status === AppointmentStatus::Confirmed && $this->hasNotStarted($appointment);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = AppointmentMailData::for($this->appointment);
        $shop = $data->shop->name;

        if ($this->audience === NotificationAudience::Shop) {
            return $this->shopMail($data, $notifiable, __('notifications.shop.confirmed.subject', ['customer' => $data->customerName(), 'short' => $data->short()]))
                ->line(__('notifications.shop.confirmed.intro', ['customer' => $data->customerName(), 'service' => $this->appointment->service_name, 'when' => $data->when()]))
                ->action(__('notifications.shop.open_calendar'), $data->calendarUrl());
        }

        $mail = $this->customerMail($data, __('notifications.customer.confirmed.subject', ['shop' => $shop]))
            ->line(__($this->afterApproval ? 'notifications.customer.confirmed.intro_approved' : 'notifications.customer.confirmed.intro', ['shop' => $shop, 'when' => $data->when()]));

        return $this->attachIcs($this->customerAction($mail, $data), $data)
            ->line(__('notifications.customer.ics_attached'))
            ->line($this->manageLine($data));
    }
}
