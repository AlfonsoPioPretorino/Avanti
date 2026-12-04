<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Domain\Features\Features;
use App\Domain\Tenancy\CurrentShop;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;

/**
 * Inventory policies: the shop must have the inventory feature (Features, per plan) AND the user an
 * active membership in it. Every ability is denied when the feature is off.
 */
trait ChecksInventoryFeature
{
    use ResolvesShopMembership;

    protected function inventoryMembership(User $user, Shop|int $shop): ?ShopMember
    {
        if (! $this->inventoryEnabled($shop)) {
            return null;
        }

        return $this->membership($user, $shop);
    }

    protected function inventoryOwner(User $user, Shop|int $shop): bool
    {
        return $this->inventoryMembership($user, $shop)?->isOwner() ?? false;
    }

    private function inventoryEnabled(Shop|int $shop): bool
    {
        if (is_int($shop)) {
            $current = app(CurrentShop::class)->get();
            $shop = $current !== null && $current->id === $shop
                ? $current
                : Shop::query()->withTrashed()->find($shop);
        }

        return $shop !== null && Features::for($shop)->enabled(Features::INVENTORY);
    }
}
