<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use Database\Factories\ShopPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A gallery photo of a shop (max 10 per shop in the MVP, enforced by App\Actions\Shop\AddShopPhotos).
 * `path` is relative to the `public` disk.
 *
 * @property int $id
 * @property int $shop_id
 * @property string $path
 * @property string|null $caption
 * @property int $sort_order
 */
#[Fillable(['path', 'caption', 'sort_order'])]
class ShopPhoto extends Model
{
    use BelongsToShop;

    /** @use HasFactory<ShopPhotoFactory> */
    use HasFactory;

    public const int MAX_PER_SHOP = 10;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
