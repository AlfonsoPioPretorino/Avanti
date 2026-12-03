<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Domain\Media\ImageProcessor;
use App\Domain\Media\ImageVariant;
use App\Models\Shop;
use App\Models\ShopPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Adds photos to the shop gallery, enforcing ShopPhoto::MAX_PER_SHOP server-side. The shop row is locked
 * while counting, so two concurrent uploads cannot exceed the limit.
 */
final class AddShopPhotos
{
    public function __construct(private readonly ImageProcessor $images) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return list<ShopPhoto>
     *
     * @throws ValidationException when the gallery would exceed the limit
     */
    public function handle(Shop $shop, array $files, string $errorKey = 'photos'): array
    {
        $this->ensureRoom($shop, count($files), $errorKey);

        $paths = [];

        try {
            foreach ($files as $file) {
                $paths[] = $this->images->store($file, UpdateShopImage::directory($shop, 'gallery'), ImageVariant::Gallery);
            }

            return DB::transaction(function () use ($shop, $paths, $errorKey): array {
                Shop::query()->whereKey($shop->getKey())->lockForUpdate()->first();

                $this->ensureRoom($shop, count($paths), $errorKey);

                $next = (int) $shop->photos()->reorder()->max('sort_order') + 1;
                $photos = [];

                foreach ($paths as $i => $path) {
                    $photos[] = $shop->photos()->create(['path' => $path, 'sort_order' => $next + $i]);
                }

                return $photos;
            });
        } catch (Throwable $e) {
            foreach ($paths as $path) {
                $this->images->delete($path);
            }

            throw $e;
        }
    }

    public static function remaining(Shop $shop): int
    {
        return max(0, ShopPhoto::MAX_PER_SHOP - $shop->photos()->reorder()->count());
    }

    private function ensureRoom(Shop $shop, int $adding, string $errorKey): void
    {
        if ($adding > self::remaining($shop)) {
            throw ValidationException::withMessages([
                $errorKey => __('settings.branding.gallery_limit', ['max' => ShopPhoto::MAX_PER_SHOP]),
            ]);
        }
    }
}
