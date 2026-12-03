<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;

/**
 * Policies always derive the user's role from the database, using the shop_id of the model being
 * authorised: never from the CurrentShop or the global scope alone.
 */
trait ResolvesShopMembership
{
    protected function membership(User $user, Shop|int $shop): ?ShopMember
    {
        if ($user->isBlocked()) {
            return null;
        }

        return $user->membershipFor($shop);
    }

    protected function isOwner(User $user, Shop|int $shop): bool
    {
        return $this->membership($user, $shop)?->isOwner() ?? false;
    }
}
