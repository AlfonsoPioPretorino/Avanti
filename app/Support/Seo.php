<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Defaults for the SEO tags rendered by `partials.head` (description, canonical URL, Open Graph image).
 */
final class Seo
{
    public const int DESCRIPTION_LIMIT = 160;

    /** Brand image for Open Graph / Twitter cards (1200×630, built from branding/avanti-logo/png). */
    public const string DEFAULT_IMAGE = 'images/brand/avanti-og.png';

    private function __construct() {}

    /** Plain-text, single-line description of at most 160 characters; the generic one when empty. */
    public static function description(?string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $text)));

        if ($text === '') {
            $text = (string) __('public.seo.default_description');
        }

        return Str::limit($text, self::DESCRIPTION_LIMIT - 1, '…', preserveWords: true);
    }

    /** The current URL without query string (tracking parameters such as `utm_source` never become canonical). */
    public static function canonical(): string
    {
        return url()->current();
    }

    public static function defaultImage(): string
    {
        return asset(self::DEFAULT_IMAGE);
    }
}
