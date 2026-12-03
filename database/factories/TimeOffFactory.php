<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to a full day off (UTC) a week from now, for a new member of the same shop.
 *
 * @extends Factory<TimeOff>
 */
class TimeOffFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = CarbonImmutable::now('UTC')->addWeek()->startOfDay();

        return [
            'shop_id' => Shop::factory(),
            'shop_member_id' => fn (array $attributes) => ShopMember::factory()->state(['shop_id' => $attributes['shop_id']]),
            'starts_at' => $start,
            'ends_at' => $start->addDay(),
            'reason' => null,
        ];
    }

    public function forMember(ShopMember $member): static
    {
        return $this->state(fn (array $attributes) => [
            'shop_id' => $member->shop_id,
            'shop_member_id' => $member->id,
        ]);
    }
}
