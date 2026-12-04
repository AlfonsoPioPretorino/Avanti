<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Shop;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * No Super Admin bypass on purpose: the admin acts through Filament or (Phase 2) impersonation.
 */
class ShopPolicy
{
    use ResolvesShopMembership;

    public function view(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    public function update(User $user, Shop $shop): bool
    {
        return $this->isOwner($user, $shop);
    }

    public function delete(User $user, Shop $shop): bool
    {
        return $this->isOwner($user, $shop);
    }

    public function manageMembers(User $user, Shop $shop): bool
    {
        return $this->isOwner($user, $shop);
    }

    /**
     * Customer analytics (/gestione/{shop}/statistiche): owners only. The page shows the whole shop's
     * revenue and customer rankings, which staff permissions don't cover (decided 2026-12-04).
     */
    public function viewAnalytics(User $user, Shop $shop): bool
    {
        return $this->isOwner($user, $shop);
    }
}
