<?php

declare(strict_types=1);

namespace App\Domain\Ratings;

use App\Enums\RatingStatus;
use Illuminate\Support\Facades\DB;

/**
 * Keeps `shops.rating_count` / `shops.rating_avg` equal to the shop's PUBLISHED ratings
 * (docs/09-RATINGS.md §9). Every action that changes what is published runs, in ONE transaction:
 * lock() first (shop row, FOR UPDATE), then its change, then recalculate(). Two concurrent ratings of
 * the same shop are serialised by the shop row lock, so the count can never end up wrong.
 * Written with the query builder: no model events, `updated_at` untouched.
 */
final class ShopRatingAggregate
{
    private function __construct() {}

    public static function lock(int $shopId): void
    {
        DB::table('shops')->where('id', $shopId)->lockForUpdate()->first(['id']);
    }

    public static function recalculate(int $shopId): void
    {
        $row = DB::table('shop_ratings')
            ->where('shop_id', $shopId)
            ->where('status', RatingStatus::Published->value)
            ->selectRaw('COUNT(*) as aggregate_count, AVG(stars) as aggregate_avg')
            ->first();

        $count = (int) ($row->aggregate_count ?? 0);

        DB::table('shops')->where('id', $shopId)->update([
            'rating_count' => $count,
            'rating_avg' => $count > 0 ? round((float) $row->aggregate_avg, 2) : null,
        ]);
    }
}
