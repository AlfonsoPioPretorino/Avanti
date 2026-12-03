<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Italian tax code (Codice Fiscale) of a business: either the 16-character personal format (sole traders),
 * omocodia substitutions included, with its check character, or the 11-digit numeric code of a company
 * (validated as a Partita IVA). Case and spaces are tolerated (see self::normalise()).
 */
final class CodiceFiscale implements ValidationRule
{
    private const string PERSONAL_PATTERN = '/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/';

    /** Values of characters in odd positions (1st, 3rd, …), digits map like the letter at the same index. */
    private const array ODD_VALUES = [
        1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23,
    ];

    /** Omocodia: letters replacing digits 0–9. */
    private const string OMOCODIA = 'LMNPQRSTUV';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('settings.validation.codice_fiscale')->translate();
        }
    }

    public static function normalise(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $value));
    }

    public static function isValid(string $value): bool
    {
        $value = self::normalise($value);

        if (preg_match('/^\d{11}$/', $value) === 1) {
            return PartitaIva::isValid($value);
        }

        if (preg_match(self::PERSONAL_PATTERN, $value) !== 1) {
            return false;
        }

        $day = (int) strtr(substr($value, 9, 2), self::OMOCODIA, '0123456789');

        if (! (($day >= 1 && $day <= 31) || ($day >= 41 && $day <= 71))) {
            return false;
        }

        return self::checkCharacter(substr($value, 0, 15)) === $value[15];
    }

    /** Check character for the first 15 characters of a personal code (uppercase). */
    public static function checkCharacter(string $fifteen): string
    {
        $sum = 0;

        for ($i = 0; $i < 15; $i++) {
            $char = $fifteen[$i];
            $index = ctype_digit($char) ? (int) $char : ord($char) - ord('A');

            // Positions are 1-based in the specification: index 0 is the 1st (odd) character.
            $sum += $i % 2 === 0 ? self::ODD_VALUES[$index] : $index;
        }

        return chr(ord('A') + $sum % 26);
    }
}
