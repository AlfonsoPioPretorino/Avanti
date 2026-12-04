<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Policies\Concerns\ChecksInventoryFeature;

/**
 * Product sales (only when the shop has the inventory feature, see Features).
 *
 * - Any active member records sales (they are the seller) and sees the sales list, filtered with
 *   Sale::visibleTo(): owners every sale, staff only their own.
 * - Returns are owner-only (they put stock back and undo revenue).
 *
 * Always uses the sale's own shop_id. No Super Admin bypass (impersonation only, via the trait).
 */
class SalePolicy
{
    use ChecksInventoryFeature;

    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->inventoryMembership($user, $shop) !== null;
    }

    public function view(User $user, Sale $sale): bool
    {
        $membership = $this->inventoryMembership($user, $sale->shop_id);

        return $membership !== null && (
            $membership->isOwner()
            || ($membership->exists && $sale->shop_member_id !== null && (int) $membership->getKey() === $sale->shop_member_id)
        );
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->inventoryMembership($user, $shop) !== null;
    }

    /** Return items of a sale (stock back in). */
    public function returnItems(User $user, Sale $sale): bool
    {
        return $this->inventoryOwner($user, $sale->shop_id);
    }
}
