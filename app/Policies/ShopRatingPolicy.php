<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Category;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Ratings (docs/09-RATINGS.md §9). The rating's own `shop_id`/`user_id` decide, never an id from the client.
 * - update / delete: the author (eligibility is checked by SubmitRating; deleting is always allowed);
 * - reply: an owner of the rating's shop, on a published rating, never in a health category;
 * - report: any verified, not blocked user except the author, on a published rating;
 * - moderate (hide / restore / dismiss reports): Super Admin only.
 */
class ShopRatingPolicy
{
    use ResolvesShopMembership;

    public function update(User $user, ShopRating $rating): bool
    {
        return ! $user->isBlocked() && $rating->user_id === $user->id;
    }

    public function delete(User $user, ShopRating $rating): bool
    {
        return $rating->user_id === $user->id;
    }

    public function reply(User $user, ShopRating $rating): bool
    {
        return $rating->isPublished()
            && $this->isOwner($user, $rating->shop_id)
            && ! self::isHealth($rating->shop_id);
    }

    public function report(User $user, ShopRating $rating): bool
    {
        return $rating->isPublished()
            && ! $user->isBlocked()
            && $user->hasVerifiedEmail()
            && $rating->user_id !== $user->id;
    }

    public function moderate(User $user, ShopRating $rating): bool
    {
        return $user->is_super_admin && ! $user->isBlocked();
    }

    private static function isHealth(int $shopId): bool
    {
        return Category::query()
            ->whereKey(Shop::query()->withTrashed()->whereKey($shopId)->select('category_id'))
            ->where('is_health', true)
            ->exists();
    }
}
