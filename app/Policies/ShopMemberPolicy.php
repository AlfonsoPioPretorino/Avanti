<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Every check uses the target member's own `shop_id`, so a member of another shop is never
 * authorised even if it slipped past the global scope. No Super Admin bypass.
 */
class ShopMemberPolicy
{
    use ResolvesShopMembership;

    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    public function view(User $user, ShopMember $member): bool
    {
        return $this->membership($user, $member->shop_id) !== null;
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->isOwner($user, $shop);
    }

    public function update(User $user, ShopMember $member): bool
    {
        return $this->isOwner($user, $member->shop_id);
    }

    /**
     * Changing role to staff or deactivating: never allowed for the last active owner.
     */
    public function demote(User $user, ShopMember $member): bool
    {
        return $this->isOwner($user, $member->shop_id) && ! $member->isLastOwner();
    }

    public function delete(User $user, ShopMember $member): bool
    {
        return $this->isOwner($user, $member->shop_id) && ! $member->isLastOwner();
    }
}
