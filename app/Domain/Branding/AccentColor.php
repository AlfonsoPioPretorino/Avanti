<?php

declare(strict_types=1);

namespace App\Domain\Branding;

use InvalidArgumentException;

/**
 * Shop accent colour (docs/01-PRODUCT-SPEC.md §4.3, docs/06-UI-GUIDELINES.md).
 *
 * The accent is used as background of buttons with white text, so it must reach the WCAG AA contrast
 * ratio for normal text (4.5:1) against white; otherwise Avanti's brand-700 is used instead.
 */
final class AccentColor
{
    /** Avanti brand-700 (5.41:1 on white). */
    public const string FALLBACK = '#C2372E';

    public const float MIN_CONTRAST = 4.5;

    private const string PATTERN = '/^#[0-9A-Fa-f]{6}$/';

    private function __construct() {}

    public static function isValid(?string $hex): bool
    {
        return $hex !== null && preg_match(self::PATTERN, $hex) === 1;
    }

    /** "#c2372e" → "#C2372E"; null for invalid or empty input. */
    public static function normalise(?string $hex): ?string
    {
        $hex = $hex === null ? null : trim($hex);

        if ($hex !== null && $hex !== '' && ! str_starts_with($hex, '#')) {
            $hex = '#'.$hex;
        }

        return self::isValid($hex) ? strtoupper((string) $hex) : null;
    }

    /** True when white text on this colour is readable (contrast ≥ 4.5:1). */
    public static function isAccessible(?string $hex): bool
    {
        return self::isValid($hex) && self::contrastRatio((string) $hex, '#FFFFFF') >= self::MIN_CONTRAST;
    }

    /** The colour to actually use: the shop's own if accessible, otherwise the Avanti fallback. */
    public static function effective(?string $hex): string
    {
        return self::isAccessible($hex) ? strtoupper((string) $hex) : self::FALLBACK;
    }

    /** WCAG 2.x contrast ratio between two "#RRGGBB" colours, from 1.0 to 21.0. */
    public static function contrastRatio(string $foreground, string $background = '#FFFFFF'): float
    {
        $a = self::relativeLuminance($foreground);
        $b = self::relativeLuminance($background);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    public static function relativeLuminance(string $hex): float
    {
        if (! self::isValid($hex)) {
            throw new InvalidArgumentException("Invalid hex colour [{$hex}].");
        }

        $channel = static function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(substr($hex, 1, 2))
            + 0.7152 * $channel(substr($hex, 3, 2))
            + 0.0722 * $channel(substr($hex, 5, 2));
    }
}
