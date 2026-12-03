<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Shop;
use App\Models\ShopPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Points to a (non-existent) file on the public disk; tests that need the file use Storage::fake().
 *
 * @extends Factory<ShopPhoto>
 */
class ShopPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'path' => 'shops/'.Str::lower((string) Str::ulid()).'/gallery/'.Str::random(40).'.webp',
            'caption' => fake()->optional()->sentence(4),
            'sort_order' => 0,
        ];
    }
}
