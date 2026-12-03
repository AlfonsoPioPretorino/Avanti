<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Closure;
use App\Models\Shop;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Every member sees the closures; only owners add or remove them. Checks use the closure's own
 * shop_id, never the current shop alone.
 */
class ClosurePolicy
{
    use ResolvesShopMembership;

    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->isOwner($user, $shop);
    }

    public function delete(User $user, Closure $closure): bool
    {
        return $this->isOwner($user, $closure->shop_id);
    }
}
