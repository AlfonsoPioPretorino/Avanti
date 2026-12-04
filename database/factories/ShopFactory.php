<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Shop\BookingSettings;
use App\Enums\LocationSource;
use App\Enums\ShopStatus;
use App\Models\Category;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Shop>
 */
class ShopFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'category_id' => Category::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'description' => fake()->sentence(12),
            'status' => ShopStatus::Draft,
            'is_published' => false,
            'address_line' => fake()->streetAddress(),
            'postal_code' => fake()->numerify('#####'),
            'city' => fake()->city(),
            'province' => Str::upper(fake()->lexify('??')),
            'country' => 'IT',
            'phone' => '+39'.fake()->numerify('3#########'),
            'email' => fake()->unique()->safeEmail(),
            'timezone' => 'Europe/Rome',
            'booking_settings' => BookingSettings::defaults(),
            'plan_code' => 'free',
        ];
    }

    /** Pinned on the map (as if geocoded). */
    public function located(float $latitude, float $longitude): static
    {
        return $this->state(fn (array $attributes) => [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_source' => LocationSource::Geocoded,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ShopStatus::Active]);
    }

    /**
     * Active and visible in public search.
     */
    public function published(): static
    {
        return $this->active()->state(fn (array $attributes) => ['is_published' => true]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ShopStatus::Suspended]);
    }
}
