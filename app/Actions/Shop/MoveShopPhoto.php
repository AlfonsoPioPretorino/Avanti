<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Models\ShopPhoto;
use Illuminate\Support\Facades\DB;

/**
 * Moves a gallery photo one position up or down, renumbering the whole gallery (0, 1, 2, …).
 */
final class MoveShopPhoto
{
    public function handle(ShopPhoto $photo, bool $up): void
    {
        DB::transaction(function () use ($photo, $up): void {
            $shop = $photo->shop()->firstOrFail();
            $ids = $shop->photos()->lockForUpdate()->pluck('id')->all();

            $from = array_search($photo->id, $ids, true);
            $to = $from === false ? false : ($up ? $from - 1 : $from + 1);

            if ($from === false || $to < 0 || $to >= count($ids)) {
                return;
            }

            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

            foreach ($ids as $position => $id) {
                $shop->photos()->whereKey($id)->update(['sort_order' => $position]);
            }
        });
    }
}
