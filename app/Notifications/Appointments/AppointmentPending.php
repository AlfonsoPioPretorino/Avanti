<?php

declare(strict_types=1);

namespace App\Notifications\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationAudience;
use App\Models\Appointment;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * `appointment.pending`: an online request waiting for the shop's approval. Customer: "in attesa di
 * conferma"; shop: "da confermare" with a link to the calendar.
 */
class AppointmentPending extends AppointmentNotification
{
    protected function isStillRelevant(Appointment $appointment): bool
    {
        return $appointment->status === AppointmentStatus::Pending && $this->hasNotStarted($appointment);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = AppointmentMailData::for($this->appointment);
        $shop = $data->shop->name;

        if ($this->audience === NotificationAudience::Shop) {
            return $this->shopMail($data, $notifiable, __('notifications.shop.pending.subject', ['customer' => $data->customerName(), 'short' => $data->short()]))
                ->line(__('notifications.shop.pending.intro', ['customer' => $data->customerName(), 'service' => $this->appointment->service_name, 'when' => $data->when()]))
                ->line(__('notifications.shop.pending.action_needed'))
                ->action(__('notifications.shop.open_calendar'), $data->calendarUrl());
        }

        $mail = $this->customerMail($data, __('notifications.customer.pending.subject', ['shop' => $shop]))
            ->line(__('notifications.customer.pending.intro', ['shop' => $shop, 'when' => $data->when()]))
            ->line(__('notifications.customer.pending.waiting', ['shop' => $shop]));

        return $this->customerAction($mail, $data);
    }
}
