<?php

declare(strict_types=1);

namespace App\Actions\Hours;

use App\Models\TimeOff;

/**
 * Authorisation is the caller's job (TimeOffPolicy::delete).
 */
final class DeleteTimeOff
{
    public function handle(TimeOff $timeOff): void
    {
        $timeOff->delete();
    }
}
