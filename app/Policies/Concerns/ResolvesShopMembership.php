<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Domain\Tenancy\Impersonation;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;

/**
 * Policies always derive the user's role from the database, using the shop_id of the model being
 * authorised: never from the CurrentShop or the global scope alone.
 *
 * The only exception is a Super Admin impersonating exactly that shop (Impersonation, session-based):
 * they get a virtual, non-persisted owner membership. Records of any other shop are still denied.
 */
trait ResolvesShopMembership
{
    protected function membership(User $user, Shop|int $shop): ?ShopMember
    {
        if ($user->isBlocked()) {
            return null;
        }

        return app(Impersonation::class)->membershipFor($user, $shop) ?? $user->membershipFor($shop);
    }

    protected function isOwner(User $user, Shop|int $shop): bool
    {
        return $this->membership($user, $shop)?->isOwner() ?? false;
    }
}
