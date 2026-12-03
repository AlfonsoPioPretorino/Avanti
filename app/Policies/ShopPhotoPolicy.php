<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ShopPhoto;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Gallery photos are managed by owners only; checks use the photo's own `shop_id`.
 */
class ShopPhotoPolicy
{
    use ResolvesShopMembership;

    public function update(User $user, ShopPhoto $photo): bool
    {
        return $this->isOwner($user, $photo->shop_id);
    }

    public function delete(User $user, ShopPhoto $photo): bool
    {
        return $this->isOwner($user, $photo->shop_id);
    }
}
