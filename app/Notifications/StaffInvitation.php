<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Shop;
use App\Models\ShopMember;
use App\Notifications\Mail\BrandedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * `staff.invitation` (docs/01-PRODUCT-SPEC.md §4.8): e-mail with a temporary signed link to
 * /invito/{member}/{token}. The URL is built when the invitation is created, so the 7-day validity
 * starts then (not when the queue worker runs). Only plain strings are queued, no models.
 * Avanti-branded layout (BrandedMail).
 */
class StaffInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public const int VALID_DAYS = 7;

    public readonly string $url;

    public readonly string $shopName;

    public readonly string $displayName;

    public readonly string $email;

    public function __construct(Shop $shop, ShopMember $member, public readonly string $inviterName, string $plainToken)
    {
        $this->shopName = $shop->name;
        $this->displayName = $member->display_name;
        $this->email = (string) $member->getAttribute('invited_email');
        $this->url = URL::temporarySignedRoute(
            'invitations.show',
            Carbon::now()->addDays(self::VALID_DAYS),
            ['member' => $member->id, 'token' => $plainToken],
        );
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return BrandedMail::make(reason: __('notifications.footer.invitation', ['inviter' => $this->inviterName, 'shop' => $this->shopName]))
            ->subject(__('staff.invitation.mail.subject', ['shop' => $this->shopName]))
            ->greeting(__('staff.invitation.mail.greeting', ['name' => $this->displayName]))
            ->line(__('staff.invitation.mail.intro', ['inviter' => $this->inviterName, 'shop' => $this->shopName]))
            ->line(__('staff.invitation.mail.account', ['email' => $this->email]))
            ->action(__('staff.invitation.mail.action'), $this->url)
            ->line(__('staff.invitation.mail.expiry', ['days' => self::VALID_DAYS]))
            ->line(__('staff.invitation.mail.ignore'))
            ->salutation(__('staff.invitation.mail.salutation'));
    }
}
