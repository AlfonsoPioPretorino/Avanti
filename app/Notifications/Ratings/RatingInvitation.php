<?php

declare(strict_types=1);

namespace App\Notifications\Ratings;

use App\Domain\Branding\AccentColor;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\Mail\BrandedMail;
use App\Support\DateFormat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * `rating.invitation` (docs/09-RATINGS.md §5): "Com'è andata da …?" the day after a completed visit,
 * sent by avanti:rating-invitations. Plain data only is queued. The footer has a one-click opt-out
 * (signed link, no login) and the preference is re-checked when the mail is actually sent.
 */
class RatingInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public string $shopName;

    public string $accent;

    public string $rateUrl;

    public string $visitDate;

    public function __construct(Shop $shop, Appointment $visit)
    {
        $this->shopName = $shop->name;
        $this->accent = AccentColor::effective($shop->getAttribute('accent_color'));
        $this->rateUrl = route('ratings.create', $shop);
        $this->visitDate = DateFormat::date($visit->starts_at, $shop->timezone);

        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User
            && $notifiable->notify_rating_invitations
            && ! $notifiable->isBlocked()
            && ! $notifiable->trashed();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = BrandedMail::make(
            reason: __('ratings.mail.footer', ['shop' => $this->shopName]),
            accent: $this->accent,
            preferencesUrl: $notifiable instanceof User ? self::unsubscribeUrl($notifiable) : null,
            preferencesText: __('ratings.mail.preferences'),
            preferencesLink: __('ratings.mail.unsubscribe'),
        )->subject(__('ratings.mail.invitation.subject', ['shop' => $this->shopName]));

        if ($notifiable instanceof User && trim((string) $notifiable->first_name) !== '') {
            $mail->greeting(__('notifications.customer.greeting', ['name' => trim((string) $notifiable->first_name)]));
        }

        return $mail
            ->line(__('ratings.mail.invitation.intro', ['shop' => $this->shopName, 'date' => $this->visitDate]))
            ->line(__('ratings.mail.invitation.why'))
            ->action(__('ratings.mail.invitation.action'), $this->rateUrl)
            ->line(__('ratings.mail.invitation.privacy'));
    }

    /** Signed, never expiring: the link must keep working in an old e-mail. */
    public static function unsubscribeUrl(User $user): string
    {
        return URL::signedRoute('ratings.unsubscribe', ['user' => $user->id]);
    }
}
