<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A bare sale line (no stock movement), for display tests. The sale and the product must belong to the
 * same shop: pass both, or let the product be created in the sale's shop.
 *
 * @extends Factory<SaleItem>
 */
class SaleItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory(),
            'shop_id' => fn (array $attributes) => Sale::query()->withoutGlobalScopes()->findOrFail($attributes['sale_id'])->shop_id,
            'product_id' => fn (array $attributes) => Product::factory()->create(['shop_id' => $attributes['shop_id']])->id,
            'product_name' => 'Shampoo nutriente 250 ml',
            'sku' => null,
            'unit_price_cents' => 1200,
            'vat_rate' => '22.00',
            'quantity' => 1,
            'returned_quantity' => 0,
            'line_total_cents' => fn (array $attributes) => $attributes['unit_price_cents'] * $attributes['quantity'],
        ];
    }
}
