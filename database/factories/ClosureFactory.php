<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ClosureSource;
use App\Models\Closure;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to a single-day manual closure two weeks from now.
 *
 * @extends Factory<Closure>
 */
class ClosureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $day = CarbonImmutable::now('Europe/Rome')->addWeeks(2)->toDateString();

        return [
            'shop_id' => Shop::factory(),
            'starts_on' => $day,
            'ends_on' => $day,
            'reason' => fake()->randomElement(['Ferie', 'Inventario', 'Lavori di ristrutturazione']),
            'source' => ClosureSource::Manual,
        ];
    }

    public function between(string $startsOn, string $endsOn): static
    {
        return $this->state(fn (array $attributes) => ['starts_on' => $startsOn, 'ends_on' => $endsOn]);
    }

    /** Closed only from $from to $to ("H:i") on each day of the closure. */
    public function hours(string $from, string $to): static
    {
        return $this->state(fn (array $attributes) => ['from_time' => $from.':00', 'to_time' => $to.':00']);
    }

    public function holiday(string $date, string $name): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_on' => $date,
            'ends_on' => $date,
            'reason' => $name,
            'source' => ClosureSource::Holiday,
        ]);
    }
}
