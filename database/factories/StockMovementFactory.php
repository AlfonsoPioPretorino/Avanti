<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A bare ledger row, for display tests only: it does NOT update the product stock. Real movements are
 * written by App\Domain\Inventory\StockLedger (or ProductFactory::withStock()).
 *
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            // Resolved after product_id (attributes are expanded in order).
            'shop_id' => fn (array $attributes) => Product::query()->withoutGlobalScopes()->withTrashed()->findOrFail($attributes['product_id'])->shop_id,
            'type' => StockMovementType::Load,
            'quantity' => 5,
            'stock_after' => 5,
            'unit_cost_cents' => null,
            'sale_item_id' => null,
            'note' => null,
            'created_by_user_id' => null,
            'created_at' => now(),
        ];
    }
}
