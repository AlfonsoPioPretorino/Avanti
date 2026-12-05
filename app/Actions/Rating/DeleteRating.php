<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Domain\Ratings\ShopRatingAggregate;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The author deletes their rating, at any time (docs/09-RATINGS.md §2): the owner's reply and the reports
 * go with it (FK cascade), the shop aggregate is recalculated under the shop row lock.
 * forUser() removes every rating and report of an account (DeleteAccount, GDPR).
 */
final class DeleteRating
{
    /**
     * @throws AuthorizationException when the rating is not the user's
     */
    public function handle(User $user, ShopRating $rating): void
    {
        if ($rating->user_id !== $user->id) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($rating): void {
            ShopRatingAggregate::lock($rating->shop_id);
            ShopRating::query()->withoutGlobalScopes()->whereKey($rating->id)->delete();
            ShopRatingAggregate::recalculate($rating->shop_id);
        });
    }

    /**
     * Every rating written by the user (aggregates recalculated, shops locked in id order) and every
     * report they filed. Runs inside the caller's transaction when there is one.
     *
     * @return int ratings deleted
     */
    public function forUser(User $user): int
    {
        return DB::transaction(function () use ($user): int {
            $shopIds = ShopRating::query()->withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->orderBy('shop_id')
                ->distinct()
                ->pluck('shop_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            $deleted = 0;

            foreach ($shopIds as $shopId) {
                ShopRatingAggregate::lock($shopId);
                $deleted += ShopRating::query()->withoutGlobalScopes()->where('shop_id', $shopId)->where('user_id', $user->id)->delete();
                ShopRatingAggregate::recalculate($shopId);
            }

            DB::table('rating_reports')->where('reporter_user_id', $user->id)->delete();

            return $deleted;
        });
    }
}
