<?php

declare(strict_types=1);

namespace App\Notifications\Appointments;

use App\Enums\NotificationAudience;
use App\Models\Appointment;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * `appointment.cancelled`, sent to the other party: cancelled by the customer → shop ("the slot is
 * free again"), by the shop → customer (with the reason, if any, and a link to book again).
 */
class AppointmentCancelled extends AppointmentNotification
{
    protected function isStillRelevant(Appointment $appointment): bool
    {
        return $appointment->status->isCancelled();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = AppointmentMailData::for($this->appointment);
        $shop = $data->shop->name;
        $reason = trim((string) $this->appointment->cancellation_reason);

        if ($this->audience === NotificationAudience::Shop) {
            $mail = $this->shopMail($data, $notifiable, __('notifications.shop.cancelled.subject', ['customer' => $data->customerName(), 'short' => $data->short()]))
                ->line(__('notifications.shop.cancelled.intro', ['customer' => $data->customerName(), 'service' => $this->appointment->service_name, 'when' => $data->when()]));

            if ($reason !== '') {
                $mail->line(__('notifications.details.reason').': '.$reason);
            }

            return $mail
                ->line(__('notifications.shop.cancelled.slot_free'))
                ->action(__('notifications.shop.open_calendar'), $data->calendarUrl());
        }

        $mail = $this->customerMail($data, __('notifications.customer.cancelled.subject', ['shop' => $shop]))
            ->line(__('notifications.customer.cancelled.intro', ['shop' => $shop, 'when' => $data->when()]));

        if ($reason !== '') {
            $mail->line(__('notifications.details.reason').': '.$reason);
        }

        $mail->line(__('notifications.customer.cancelled.book_again'));

        $bookAgain = $data->bookAgainUrl();

        return $bookAgain !== null ? $mail->action(__('notifications.customer.book_again'), $bookAgain) : $mail;
    }
}
