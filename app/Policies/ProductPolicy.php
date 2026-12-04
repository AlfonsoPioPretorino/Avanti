<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Policies\Concerns\ChecksInventoryFeature;

/**
 * Inventory products (only when the shop has the inventory feature, see Features).
 *
 * - Any active member sees the product list with prices and stock (staff sell products).
 * - Only owners create/edit/archive products, load stock, adjust it, see the movement history and
 *   the purchase cost (`viewCost`): cost is never shown to staff.
 *
 * Always uses the product's own shop_id. No Super Admin bypass (impersonation only, via the trait).
 */
class ProductPolicy
{
    use ChecksInventoryFeature;

    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->inventoryMembership($user, $shop) !== null;
    }

    /** Product page with stock history and stock forms (owner only: movements carry purchase costs). */
    public function view(User $user, Product $product): bool
    {
        return $this->inventoryOwner($user, $product->shop_id);
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->inventoryOwner($user, $shop);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->inventoryOwner($user, $product->shop_id);
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->inventoryOwner($user, $product->shop_id);
    }

    /** Load stock and adjust it after a recount. */
    public function manageStock(User $user, Product $product): bool
    {
        return $this->inventoryOwner($user, $product->shop_id);
    }

    /** See purchase costs (product cost, load unit costs). */
    public function viewCost(User $user, Shop $shop): bool
    {
        return $this->inventoryOwner($user, $shop);
    }
}
