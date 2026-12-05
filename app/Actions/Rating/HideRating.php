<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Enums\RatingStatus;

/** Super Admin hides a rating: no longer shown nor counted (audited as `rating.hidden`). */
final class HideRating extends ModerateRating
{
    protected function target(): RatingStatus
    {
        return RatingStatus::Hidden;
    }

    protected function auditAction(): string
    {
        return 'rating.hidden';
    }
}
