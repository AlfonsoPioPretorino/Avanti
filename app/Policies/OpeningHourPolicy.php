<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Shop;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Opening hours are shop-level: every member may see them, only owners change them.
 * Usage: Gate::authorize('update', [OpeningHour::class, $shop]).
 */
class OpeningHourPolicy
{
    use ResolvesShopMembership;

    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    public function update(User $user, Shop $shop): bool
    {
        return $this->isOwner($user, $shop);
    }
}
