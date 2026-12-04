<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Inventory\StockLedger;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * Active product with a realistic Italian name and no stock. Use withStock() for stock: it is booked
 * as a `load` movement through the StockLedger, so the ledger stays consistent.
 *
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->numberBetween(8, 60) * 50;

        return [
            'shop_id' => Shop::factory(),
            'name' => fake()->randomElement([
                'Shampoo nutriente', 'Balsamo districante', 'Cera opaca', 'Olio da barba', 'Lacca forte',
                'Maschera ristrutturante', 'Crema mani', 'Siero viso', 'Pettine in legno', 'Spazzola termica',
            ]).' '.fake()->numberBetween(50, 500).' ml',
            'category' => fake()->optional()->randomElement(['Capelli', 'Barba', 'Viso', 'Accessori']),
            'sku' => null,
            'barcode' => null,
            'cost_cents' => intdiv($price, 2),
            'price_cents' => $price,
            'vat_rate' => '22.00',
            'stock_quantity' => 0,
            'low_stock_threshold' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function withCodes(): static
    {
        return $this->state(fn (array $attributes) => [
            'sku' => strtoupper(fake()->unique()->bothify('??-####')),
            'barcode' => fake()->unique()->ean13(),
        ]);
    }

    public function lowStockAt(int $threshold): static
    {
        return $this->state(fn (array $attributes) => ['low_stock_threshold' => $threshold]);
    }

    /**
     * Initial stock booked as a `load` movement (stock = ledger).
     */
    public function withStock(int $quantity): static
    {
        return $this->afterCreating(function (Product $product) use ($quantity): void {
            if ($quantity <= 0) {
                return;
            }

            DB::transaction(function () use ($product, $quantity): void {
                $ledger = app(StockLedger::class);
                $ledger->record($ledger->lock($product->id), StockMovementType::Load, $quantity, [
                    'unit_cost_cents' => $product->cost_cents,
                ]);
            });

            $product->refresh();
        });
    }
}
