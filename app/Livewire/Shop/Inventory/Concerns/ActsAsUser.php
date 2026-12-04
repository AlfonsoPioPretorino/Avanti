<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Inventory\Concerns;

use App\Models\User;

/**
 * The authenticated user, recorded on stock movements and sales (`created_by_user_id`).
 */
trait ActsAsUser
{
    protected function actor(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
