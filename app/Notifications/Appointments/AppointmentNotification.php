<?php

declare(strict_types=1);

namespace App\Notifications\Appointments;

use App\Domain\Notifications\NotificationRecipients;
use App\Enums\NotificationAudience;
use App\Models\Appointment;
use App\Models\User;
use App\Notifications\Mail\BrandedMail;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base of the appointment e-mails (docs/01-PRODUCT-SPEC.md §4.8). Queued after the commit; the
 * appointment is serialised by id and re-read when the worker sends, so shouldSend() can drop mails
 * that became stale in the meantime (e.g. a confirmation for an appointment cancelled since).
 *
 * Channels are chosen in via(): SMS/WhatsApp/push can be added there later (02-ARCHITECTURE §8).
 */
abstract class AppointmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Appointment $appointment,
        public NotificationAudience $audience = NotificationAudience::Customer,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Last check when the queued mail is about to be sent. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($notifiable instanceof User && ! NotificationRecipients::canReceive($notifiable)) {
            return false;
        }

        return $this->isStillRelevant($this->appointment);
    }

    abstract public function toMail(object $notifiable): MailMessage;

    abstract protected function isStillRelevant(Appointment $appointment): bool;

    protected function hasNotStarted(Appointment $appointment): bool
    {
        return $appointment->starts_at->greaterThan(CarbonImmutable::now());
    }

    /** Customer mail skeleton: greeting, footer "why you receive this", shop accent stripe. */
    protected function customerMail(AppointmentMailData $data, string $subject, ?CarbonImmutable $previousStartsAt = null, ?string $preferencesUrl = null): MailMessage
    {
        $name = $data->customerFirstName();

        return BrandedMail::make(
            reason: __('notifications.footer.customer', ['shop' => $data->shop->name]),
            details: $data->customerDetails($previousStartsAt),
            accent: $data->accent(),
            preferencesUrl: $preferencesUrl,
        )
            ->subject($subject)
            ->greeting($name !== null ? __('notifications.customer.greeting', ['name' => $name]) : __('notifications.customer.greeting_anonymous'));
    }

    /** Shop mail skeleton: greeting by first name, link to the calendar. */
    protected function shopMail(AppointmentMailData $data, object $notifiable, string $subject, ?CarbonImmutable $previousStartsAt = null): MailMessage
    {
        $mail = BrandedMail::make(
            reason: __('notifications.footer.shop', ['shop' => $data->shop->name]),
            details: $data->shopDetails($previousStartsAt),
        )->subject($subject);

        if ($notifiable instanceof User && trim((string) $notifiable->first_name) !== '') {
            $mail->greeting(__('notifications.shop.greeting', ['name' => trim((string) $notifiable->first_name)]));
        }

        return $mail;
    }

    /** "I miei appuntamenti" link for customers with an account, else the shop's booking page when public. */
    protected function customerAction(MailMessage $mail, AppointmentMailData $data): MailMessage
    {
        $url = $data->accountUrl();

        return $url !== null ? $mail->action(__('notifications.customer.view'), $url) : $mail;
    }

    protected function attachIcs(MailMessage $mail, AppointmentMailData $data): MailMessage
    {
        return $mail->attachData($data->ics(), $data->icsFilename(), ['mime' => 'text/calendar; charset=utf-8']);
    }

    /** Self-service hint for account customers, "contact the shop" for guests. */
    protected function manageLine(AppointmentMailData $data): string
    {
        return $data->customerUser !== null
            ? __('notifications.customer.manage', ['hours' => $data->shop->booking_settings->cancellationNoticeHours])
            : __('notifications.customer.manage_guest', ['shop' => $data->shop->name]);
    }
}
