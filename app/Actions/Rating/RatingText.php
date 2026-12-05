<?php

declare(strict_types=1);

namespace App\Actions\Rating;

/**
 * Normalises the free text of a rating or a reply: plain text only (it is always escaped and never
 * auto-linked when shown), trimmed, Windows/old-Mac newlines unified, control characters removed, at most
 * two consecutive blank lines. Null when nothing is left.
 */
final class RatingText
{
    private function __construct() {}

    public static function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = str_replace(["\r\n", "\r"], "\n", $value);
        // Control characters except newline and tab.
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);
        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
