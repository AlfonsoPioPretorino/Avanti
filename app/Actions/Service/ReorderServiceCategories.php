<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\ServiceCategory;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;

final class ReorderServiceCategories
{
    /**
     * Swaps a category with its neighbour. $direction: -1 = up, +1 = down.
     */
    public function move(ServiceCategory $category, int $direction): void
    {
        /** @var Shop $shop */
        $shop = $category->shop()->firstOrFail();

        $ids = $shop->serviceCategories()->orderBy('sort_order')->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        $index = array_search($category->id, $ids, true);
        $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);

        if ($target === false || ! isset($ids[$target])) {
            return;
        }

        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

        DB::transaction(function () use ($shop, $ids): void {
            foreach ($ids as $position => $id) {
                $shop->serviceCategories()->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });
    }
}
