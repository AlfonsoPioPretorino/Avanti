<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\OpeningHour;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to Monday 09:00–18:00.
 *
 * @extends Factory<OpeningHour>
 */
class OpeningHourFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'day_of_week' => 1,
            'opens_at' => '09:00:00',
            'closes_at' => '18:00:00',
        ];
    }

    public function on(int $dayOfWeek, string $opensAt, string $closesAt): static
    {
        return $this->state(fn (array $attributes) => [
            'day_of_week' => $dayOfWeek,
            'opens_at' => $opensAt,
            'closes_at' => $closesAt,
        ]);
    }
}
