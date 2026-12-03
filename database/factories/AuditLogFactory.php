<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_user_id' => User::factory(),
            'impersonated_shop_id' => null,
            'action' => 'category.updated',
            'subject_type' => null,
            'subject_id' => null,
            'changes' => null,
            'ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }

    public function system(): static
    {
        return $this->state(fn (array $attributes) => ['actor_user_id' => null, 'ip' => null, 'user_agent' => null]);
    }
}
