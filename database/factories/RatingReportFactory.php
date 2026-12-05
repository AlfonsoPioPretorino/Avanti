<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RatingReportReason;
use App\Models\RatingReport;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatingReport>
 */
class RatingReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_rating_id' => ShopRating::factory(),
            'reporter_user_id' => User::factory(),
            'reason' => RatingReportReason::Offensive,
            'note' => null,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => ['resolved_at' => now()]);
    }
}
