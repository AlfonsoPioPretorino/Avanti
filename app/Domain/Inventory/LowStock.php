<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Domain\Features\Features;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Support\Collection;

/**
 * Low-stock alert of a shop: active products whose stock is at or below their own threshold (products
 * without a threshold never alert). Empty when the shop does not have the inventory feature.
 * Used by the dashboard card, the product list filter and the daily e-mail digest.
 */
final readonly class LowStock
{
    /**
     * @param  Collection<int, Product>  $products  most urgent first, at most $limit
     */
    private function __construct(public int $count, public Collection $products) {}

    public static function for(Shop $shop, int $limit = 5): self
    {
        if (Features::for($shop)->disabled(Features::INVENTORY)) {
            return new self(0, collect());
        }

        $query = fn () => Product::query()->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->whereNull('deleted_at')
            ->lowStock();

        $count = $query()->count();

        $products = $count === 0 ? collect() : $query()
            ->orderBy('stock_quantity')
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return new self($count, $products);
    }

    public function isEmpty(): bool
    {
        return $this->count === 0;
    }
}
