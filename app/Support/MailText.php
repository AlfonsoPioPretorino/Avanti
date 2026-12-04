<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Plain text inside the Markdown e-mail templates (emails.notification).
 *
 * Blade's `{{ }}` only escapes HTML: a customer note like `[Paga qui](https://…)` or `![](https://…)`
 * would still become a link or a remote image once the layout parses the Markdown. Here the value is
 * HTML-escaped, newlines are collapsed (no headings, lists or quotes at a line start) and Markdown
 * punctuation becomes numeric character references, which CommonMark shows as the character but never
 * treats as syntax. The plain-text part decodes the references (Markdown::renderText), so it reads
 * normally there too.
 */
final class MailText
{
    private function __construct() {}

    public static function inline(?string $value): HtmlString
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        // One pass, so the references produced for HTML characters are never re-encoded.
        return new HtmlString((string) preg_replace_callback(
            '/[&<>"\'!#()*+\-.:=\[\\\\\]^_`{|}~]/',
            fn (array $match): string => '&#'.ord($match[0]).';',
            $text,
        ));
    }
}
