<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\Service;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Service ordering. `handle()` applies a full order; `move()` swaps a service with its neighbour
 * inside the same category (what the up/down buttons do).
 */
final class ReorderServices
{
    /**
     * @param  list<int>  $orderedIds  ids of the shop's services in the desired order
     *
     * @throws InvalidArgumentException when an id does not belong to the shop
     */
    public function handle(Shop $shop, array $orderedIds): void
    {
        $orderedIds = array_values(array_unique(array_map('intval', $orderedIds)));

        $known = $shop->services()->whereIn('id', $orderedIds)->count();

        if ($known !== count($orderedIds)) {
            throw new InvalidArgumentException('Some services do not belong to the shop.');
        }

        DB::transaction(function () use ($shop, $orderedIds): void {
            foreach ($orderedIds as $position => $id) {
                $shop->services()->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });
    }

    /**
     * @param  int  $direction  -1 = up, +1 = down
     */
    public function move(Service $service, int $direction): void
    {
        /** @var Shop $shop */
        $shop = $service->shop()->firstOrFail();

        $siblings = $shop->services()
            ->where('service_category_id', $service->service_category_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $index = array_search($service->id, $siblings, true);
        $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);

        if ($target === false || ! isset($siblings[$target])) {
            return;
        }

        [$siblings[$index], $siblings[$target]] = [$siblings[$target], $siblings[$index]];

        // Renumbers only this category's services; positions are relative within a category.
        $this->handle($shop, $siblings);
    }
}
