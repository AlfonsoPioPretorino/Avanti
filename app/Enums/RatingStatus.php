<?php

declare(strict_types=1);

namespace App\Enums;

/** Moderation state of a shop rating (docs/09-RATINGS.md §6): only published ratings are shown and counted. */
enum RatingStatus: string
{
    case Published = 'published';
    case Hidden = 'hidden';

    public function label(): string
    {
        return __('enums.rating_status.'.$this->value);
    }
}
