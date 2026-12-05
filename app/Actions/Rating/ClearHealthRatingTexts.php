<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use Illuminate\Support\Facades\DB;

/**
 * Health categories show stars only (docs/09-RATINGS.md §3): when a shop moves to a health category, or a
 * category becomes a health one, the texts and owner replies of its ratings are cleared. (They are never
 * shown in a health category anyway: this removes the data too.) Stars and aggregates are untouched.
 */
final class ClearHealthRatingTexts
{
    /**
     * @param  list<int>  $shopIds
     * @return int ratings changed
     */
    public function handle(array $shopIds): int
    {
        if ($shopIds === []) {
            return 0;
        }

        return DB::table('shop_ratings')
            ->whereIn('shop_id', $shopIds)
            ->where(fn ($query) => $query->whereNotNull('body')->orWhereNotNull('reply_body'))
            ->update([
                'body' => null,
                'reply_body' => null,
                'reply_by_user_id' => null,
                'replied_at' => null,
                'reply_edited_at' => null,
            ]);
    }
}
