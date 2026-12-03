<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * PEC (posta elettronica certificata) address: a syntactically valid email. PEC providers use ordinary
 * domains, so the domain is not checked (no DNS lookups during validation).
 */
final class Pec implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('settings.validation.pec')->translate();
        }
    }

    public static function normalise(string $value): string
    {
        return strtolower(trim($value));
    }

    public static function isValid(string $value): bool
    {
        $value = self::normalise($value);

        return strlen($value) <= 255 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }
}
