<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Service;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Active service with a realistic Italian name, duration in 5-minute steps and a price in cents.
 *
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'service_category_id' => null,
            'name' => fake()->randomElement([
                'Taglio uomo', 'Taglio donna', 'Barba', 'Taglio e barba', 'Piega', 'Colore', 'Meches',
                'Shampoo e piega', 'Manicure', 'Pedicure', 'Pulizia del viso', 'Massaggio rilassante',
                'Ceretta gambe', 'Trattamento cheratina', 'Visita di controllo',
            ]),
            'description' => fake()->optional()->sentence(10),
            'duration_minutes' => fake()->numberBetween(3, 18) * 5,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => fake()->randomElement([0, 0, 5, 10]),
            'price_cents' => fake()->numberBetween(10, 120) * 50,
            'vat_rate' => '22.00',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /**
     * "Prezzo su richiesta".
     */
    public function priceOnRequest(): static
    {
        return $this->state(fn (array $attributes) => ['price_cents' => null]);
    }
}
