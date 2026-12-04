<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Sale;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A bare sale header (no lines, no stock movements), for list/permission tests. Real sales are recorded
 * by App\Actions\Inventory\RecordSale.
 *
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'customer_id' => null,
            'appointment_id' => null,
            'shop_member_id' => null,
            'created_by_user_id' => null,
            'payment_method' => PaymentMethod::Cash,
            'total_cents' => fake()->numberBetween(5, 80) * 100,
            'note' => null,
            'sold_at' => now(),
        ];
    }
}
