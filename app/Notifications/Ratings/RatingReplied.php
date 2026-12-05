<?php

declare(strict_types=1);

namespace App\Notifications\Ratings;

use App\Domain\Branding\AccentColor;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use App\Notifications\Mail\BrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Il titolare ha risposto alla tua valutazione" (docs/09-RATINGS.md §6), after the first reply only.
 * The reply itself is not copied into the e-mail: the button opens "Le mie valutazioni". Same preference
 * as the invitations (`notify_rating_invitations`).
 */
class RatingReplied extends Notification implements ShouldQueue
{
    use Queueable;

    public string $shopName;

    public string $accent;

    public function __construct(ShopRating $rating)
    {
        $shop = Shop::query()->withTrashed()->findOrFail($rating->shop_id);
        $this->shopName = $shop->name;
        $this->accent = AccentColor::effective($shop->getAttribute('accent_color'));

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
            reason: __('ratings.mail.footer_reply', ['shop' => $this->shopName]),
            accent: $this->accent,
            preferencesUrl: $notifiable instanceof User ? RatingInvitation::unsubscribeUrl($notifiable) : null,
            preferencesText: __('ratings.mail.preferences'),
            preferencesLink: __('ratings.mail.unsubscribe'),
        )->subject(__('ratings.mail.replied.subject', ['shop' => $this->shopName]));

        if ($notifiable instanceof User && trim((string) $notifiable->first_name) !== '') {
            $mail->greeting(__('notifications.customer.greeting', ['name' => trim((string) $notifiable->first_name)]));
        }

        return $mail
            ->line(__('ratings.mail.replied.intro', ['shop' => $this->shopName]))
            ->action(__('ratings.mail.replied.action'), route('account.ratings'));
    }
}
