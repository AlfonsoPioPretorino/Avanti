<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffPermission;
use App\Models\ServiceCategory;
use App\Models\Shop;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Same rules as ServicePolicy: owners and staff with `manage_services` manage categories.
 */
class ServiceCategoryPolicy
{
    use ResolvesShopMembership;

    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->canManage($user, $shop);
    }

    public function update(User $user, ServiceCategory $category): bool
    {
        return $this->canManage($user, $category->shop_id);
    }

    public function delete(User $user, ServiceCategory $category): bool
    {
        return $this->canManage($user, $category->shop_id);
    }

    private function canManage(User $user, Shop|int $shop): bool
    {
        return $this->membership($user, $shop)?->hasPermission(StaffPermission::ManageServices) ?? false;
    }
}
