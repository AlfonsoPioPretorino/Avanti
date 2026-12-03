<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\WorkingHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to Monday 09:00–18:00 for a new member of the same shop.
 *
 * @extends Factory<WorkingHour>
 */
class WorkingHourFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'shop_member_id' => fn (array $attributes) => ShopMember::factory()->state(['shop_id' => $attributes['shop_id']]),
            'day_of_week' => 1,
            'starts_at' => '09:00:00',
            'ends_at' => '18:00:00',
        ];
    }

    public function forMember(ShopMember $member): static
    {
        return $this->state(fn (array $attributes) => [
            'shop_id' => $member->shop_id,
            'shop_member_id' => $member->id,
        ]);
    }

    public function on(int $dayOfWeek, string $startsAt, string $endsAt): static
    {
        return $this->state(fn (array $attributes) => [
            'day_of_week' => $dayOfWeek,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }
}
