<?php

declare(strict_types=1);

namespace App\Actions\Favourite;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds or removes a shop from the user's favourites and returns the new state (true = favourite).
 * Only publicly visible shops can be added; removing always works (e.g. a shop that went offline).
 * Idempotent under double clicks thanks to the unique (user_id, shop_id) index.
 */
final class ToggleFavourite
{
    public function handle(User $user, Shop $shop): bool
    {
        $query = DB::table('favourites')->where('user_id', $user->id)->where('shop_id', $shop->id);

        if ($query->exists()) {
            $query->delete();

            return false;
        }

        if (! Shop::query()->publiclyVisible()->whereKey($shop->id)->exists()) {
            return false;
        }

        DB::table('favourites')->insertOrIgnore([
            'user_id' => $user->id,
            'shop_id' => $shop->id,
            'created_at' => now(),
        ]);

        return true;
    }
}
