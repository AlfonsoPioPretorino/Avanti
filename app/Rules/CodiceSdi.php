<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Codice destinatario SDI (electronic invoicing): 7 alphanumeric characters; "0000000" is valid
 * (invoices delivered via PEC or the tax drawer). Case and spaces are tolerated.
 */
final class CodiceSdi implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('settings.validation.codice_sdi')->translate();
        }
    }

    public static function normalise(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $value));
    }

    public static function isValid(string $value): bool
    {
        return preg_match('/^[A-Z0-9]{7}$/', self::normalise($value)) === 1;
    }
}
