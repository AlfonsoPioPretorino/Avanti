<?php

declare(strict_types=1);

namespace App\Notifications\Mail;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Starts every Avanti e-mail: brand layout (resources/views/vendor/mail, theme `avanti`), body template
 * `emails.notification`, Italian salutation and footer. Plain-text part is rendered from the same
 * Markdown template, so every mail has a text alternative.
 */
final class BrandedMail
{
    private function __construct() {}

    /**
     * @param  string  $reason  Footer line: why the recipient gets this e-mail.
     * @param  array<string, string>  $details  Label => value rows shown in a panel.
     * @param  string|null  $accent  Shop accent colour for the stripe above the card (made contrast-safe by the layout).
     * @param  string|null  $preferencesUrl  Footer link to the notification preferences.
     * @param  string|null  $preferencesText  Footer sentence before that link (default: the reminders wording).
     * @param  string|null  $preferencesLink  Text of that link (default "Gestisci le notifiche").
     */
    public static function make(string $reason, array $details = [], ?string $accent = null, ?string $preferencesUrl = null, ?string $preferencesText = null, ?string $preferencesLink = null): MailMessage
    {
        return (new MailMessage)
            ->markdown('emails.notification', [
                'details' => $details,
                'accent' => $accent,
                'reason' => $reason,
                'preferencesUrl' => $preferencesUrl,
                'preferencesText' => $preferencesText,
                'preferencesLink' => $preferencesLink,
            ])
            ->salutation(__('notifications.salutation'));
    }
}
