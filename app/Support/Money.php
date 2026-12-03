<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Money is always integer cents, EUR, VAT included.
 *
 * Output format (deterministic, no ICU currency patterns): "€ 1.234,56"
 *  - separator between "€" and the amount is a regular ASCII space (U+0020), matching the documented
 *    format literally; wrap in `whitespace-nowrap` in the UI to avoid line breaks;
 *  - negative amounts put the sign first: "-€ 1.234,56".
 */
final class Money
{
    private const string SYMBOL = '€';

    /** Upper bound for parsed input (≈ 10 trillion euros), keeps results well inside PHP_INT_MAX. */
    private const int MAX_EURO_DIGITS = 13;

    private function __construct() {}

    /**
     * Format cents as "€ 1.234,56". Accepts int only: with strict_types a float throws TypeError.
     */
    public static function format(int $cents): string
    {
        $negative = $cents < 0;
        // String arithmetic: exact for every int, including PHP_INT_MIN.
        $digits = str_pad(ltrim((string) $cents, '-'), 3, '0', STR_PAD_LEFT);
        $euros = substr($digits, 0, -2);
        $decimals = substr($digits, -2);
        $grouped = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $euros);

        return ($negative ? '-' : '').self::SYMBOL.' '.$grouped.','.$decimals;
    }

    /**
     * Parse Italian-formatted user input into cents. Returns null when the input is not a valid,
     * non-negative amount.
     *
     * Accepted: "12", "12,5", "12,50", "1234,56", "1.234,56", "€ 12,50", "12,50 €" (surrounding
     * spaces/NBSP ignored). Rules: comma is the only decimal separator (max 2 decimals); dots are
     * thousands separators only and must form proper 3-digit groups, so "12.50" is rejected as
     * ambiguous. Negative values, empty strings and anything else → null.
     */
    public static function parse(string $input): ?int
    {
        $value = trim(str_replace([self::SYMBOL, "\u{00A0}"], ['', ' '], $input));

        if (preg_match('/^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/', $value, $m) !== 1) {
            return null;
        }

        $euros = ltrim(str_replace('.', '', $m[1]), '0');
        if (strlen($euros) > self::MAX_EURO_DIGITS) {
            return null;
        }

        $decimals = str_pad($m[2] ?? '', 2, '0');

        return (int) ($euros.$decimals);
    }
}
