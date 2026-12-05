<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RatingStatus;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A published rating with a visit 3 days ago. Does NOT update the shop aggregate: tests that need it
 * call App\Domain\Ratings\ShopRatingAggregate::recalculate() (or go through the actions).
 *
 * @extends Factory<ShopRating>
 */
class ShopRatingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'user_id' => User::factory(),
            'customer_id' => null,
            'appointment_id' => null,
            'visited_at' => CarbonImmutable::now('UTC')->subDays(3)->setTime(9, 0),
            'stars' => fake()->numberBetween(3, 5),
            'body' => fake()->optional(0.7)->sentence(12),
            'status' => RatingStatus::Published,
        ];
    }

    public function stars(int $stars): static
    {
        return $this->state(fn (array $attributes) => ['stars' => $stars]);
    }

    public function hidden(string $reason = 'Linguaggio offensivo'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => RatingStatus::Hidden,
            'hidden_reason' => $reason,
            'hidden_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    public function withReply(string $body = 'Grazie per la visita!', ?User $by = null): static
    {
        return $this->state(fn (array $attributes) => [
            'reply_body' => $body,
            'reply_by_user_id' => $by?->id,
            'replied_at' => CarbonImmutable::now('UTC'),
        ]);
    }
}
