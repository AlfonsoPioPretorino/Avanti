<?php

declare(strict_types=1);

namespace App\Domain\Ratings;

use App\Models\User;

/**
 * The name shown on a rating (docs/09-RATINGS.md §4, §7): first name + last initial ("Giulia B."),
 * derived at render time and never stored. Health categories: "Paziente verificato", never a name.
 */
final class AuthorName
{
    private function __construct() {}

    public static function for(?User $user, bool $health): string
    {
        if ($health) {
            return __('ratings.author.health');
        }

        $first = trim((string) $user?->first_name);

        if ($user === null || $user->trashed() || $first === '') {
            return __('ratings.author.unknown');
        }

        $last = trim((string) $user->last_name);

        return $last === '' ? $first : $first.' '.mb_strtoupper(mb_substr($last, 0, 1)).'.';
    }
}
