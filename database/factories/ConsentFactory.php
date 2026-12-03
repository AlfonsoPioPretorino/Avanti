<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ConsentType;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Consent>
 */
class ConsentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => fake()->randomElement(ConsentType::cases()),
            'granted' => true,
            'document_version' => '2026-12-01',
            'ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }

    public function type(ConsentType $type): static
    {
        return $this->state(fn (array $attributes) => ['type' => $type]);
    }

    public function withdrawn(): static
    {
        return $this->state(fn (array $attributes) => ['granted' => false]);
    }
}
