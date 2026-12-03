<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffPermission;
use App\Models\Service;
use App\Models\Shop;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Any active member may see the services; owners and staff with `manage_services` may change them.
 * Checks always use the service's own shop_id (never the CurrentShop). No Super Admin bypass.
 */
class ServicePolicy
{
    use ResolvesShopMembership;

    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    public function view(User $user, Service $service): bool
    {
        return $this->membership($user, $service->shop_id) !== null;
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->canManage($user, $shop);
    }

    /**
     * Reordering services (and categories) of a whole shop.
     */
    public function reorder(User $user, Shop $shop): bool
    {
        return $this->canManage($user, $shop);
    }

    public function update(User $user, Service $service): bool
    {
        return $this->canManage($user, $service->shop_id);
    }

    public function delete(User $user, Service $service): bool
    {
        return $this->canManage($user, $service->shop_id);
    }

    private function canManage(User $user, Shop|int $shop): bool
    {
        return $this->membership($user, $shop)?->hasPermission(StaffPermission::ManageServices) ?? false;
    }
}
