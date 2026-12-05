<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Enums\RatingStatus;

/** Super Admin publishes a hidden rating again (audited as `rating.restored`). */
final class RestoreRating extends ModerateRating
{
    protected function target(): RatingStatus
    {
        return RatingStatus::Published;
    }

    protected function auditAction(): string
    {
        return 'rating.restored';
    }
}
