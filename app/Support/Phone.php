<?php

declare(strict_types=1);

namespace App\Support;

use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Phone helpers on top of propaganistas/laravel-phone. Default region is IT (numbers without a
 * "+" prefix are read as Italian); numbers with an explicit international prefix keep their country.
 *
 * Invalid or unparsable input returns null (never throws), so callers can fall back to the raw value
 * or show a validation error. For form validation prefer the package's `phone:INTERNATIONAL,IT` rule.
 */
final class Phone
{
    public const string DEFAULT_REGION = 'IT';

    private function __construct() {}

    /** Normalise to E.164 for storage: "333 1234567" → "+393331234567". */
    public static function toE164(?string $raw, string $region = self::DEFAULT_REGION): ?string
    {
        return self::parse($raw, $region)?->formatE164();
    }

    /** Display format, international: "+39 333 123 4567". */
    public static function formatInternational(?string $raw, string $region = self::DEFAULT_REGION): ?string
    {
        return self::parse($raw, $region)?->formatInternational();
    }

    private static function parse(?string $raw, string $region): ?PhoneNumber
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        try {
            $phone = new PhoneNumber(trim($raw), $region);

            return $phone->isValid() ? $phone : null;
        } catch (Throwable) {
            return null;
        }
    }
}
