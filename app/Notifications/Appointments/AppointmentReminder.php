<?php

declare(strict_types=1);

namespace App\Notifications\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * `appointment.reminder`: ~24 h before a confirmed appointment (avanti:send-reminders). Customers with
 * an account can switch reminders off: the footer links to the profile preferences.
 */
class AppointmentReminder extends AppointmentNotification
{
    protected function isStillRelevant(Appointment $appointment): bool
    {
        return $appointment->status === AppointmentStatus::Confirmed && $this->hasNotStarted($appointment);
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($notifiable instanceof User && ! $notifiable->notify_reminders) {
            return false;
        }

        return parent::shouldSend($notifiable, $channel);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = AppointmentMailData::for($this->appointment);
        $shop = $data->shop->name;

        $mail = $this->customerMail(
            $data,
            __('notifications.customer.reminder.subject', ['shop' => $shop]),
            preferencesUrl: $notifiable instanceof User ? route('account.profile') : null,
        )
            ->line(__('notifications.customer.reminder.intro', ['shop' => $shop, 'when' => $data->when()]));

        return $this->customerAction($mail, $data)
            ->line(__('notifications.customer.reminder.cannot_come', ['shop' => $shop]));
    }
}
