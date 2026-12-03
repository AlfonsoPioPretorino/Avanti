<?php

declare(strict_types=1);

namespace App\Actions\Hours;

use App\Models\Closure;

/**
 * Authorisation is the caller's job (ClosurePolicy::delete). A deleted holiday closure shows up
 * again among the suggestions.
 */
final class DeleteClosure
{
    public function handle(Closure $closure): void
    {
        $closure->delete();
    }
}
