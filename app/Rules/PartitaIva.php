<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Italian VAT number (Partita IVA): 11 digits, the last one a Luhn-style check digit.
 * Spaces and an optional "IT" prefix are tolerated (see self::normalise()).
 */
final class PartitaIva implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('settings.validation.partita_iva')->translate();
        }
    }

    /** "IT 0123 4567 890" → "01234567890". */
    public static function normalise(string $value): string
    {
        $value = strtoupper((string) preg_replace('/\s+/', '', $value));

        return str_starts_with($value, 'IT') ? substr($value, 2) : $value;
    }

    public static function isValid(string $value): bool
    {
        $value = self::normalise($value);

        if (preg_match('/^\d{11}$/', $value) !== 1 || $value === '00000000000') {
            return false;
        }

        return self::checkDigit(substr($value, 0, 10)) === (int) $value[10];
    }

    /** Check digit for the first 10 digits. */
    public static function checkDigit(string $tenDigits): int
    {
        $sum = 0;

        for ($i = 0; $i < 10; $i++) {
            $digit = (int) $tenDigits[$i];

            if ($i % 2 === 1) {
                $digit *= 2;
                $digit = $digit > 9 ? $digit - 9 : $digit;
            }

            $sum += $digit;
        }

        return (10 - $sum % 10) % 10;
    }
}
