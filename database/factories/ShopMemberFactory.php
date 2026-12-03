<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ShopRole;
use App\Enums\StaffPermission;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to an active staff member with a login and the default staff permissions.
 *
 * @extends Factory<ShopMember>
 */
class ShopMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'user_id' => User::factory(),
            'display_name' => fake()->firstName(),
            'role' => ShopRole::Staff,
            'permissions' => StaffPermission::defaults(),
            'calendar_color' => fake()->randomElement(['#C2372E', '#F47B45', '#2F6FDE', '#2E9E6B', '#8E44AD', '#D4A017']),
            'is_bookable' => true,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function owner(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => ShopRole::Owner,
            'permissions' => [],
        ]);
    }

    public function staff(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => ShopRole::Staff,
            'permissions' => StaffPermission::defaults(),
        ]);
    }

    /**
     * Staff member without a login (calendar only).
     */
    public function withoutLogin(): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /**
     * @param  list<StaffPermission>  $permissions
     */
    public function withPermissions(array $permissions): static
    {
        return $this->state(fn (array $attributes) => ['permissions' => $permissions]);
    }
}
