<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Domain\Media\ImageProcessor;
use App\Domain\Media\ImageVariant;
use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

/**
 * Replaces or removes the shop logo or cover. The old file is deleted only after the new one is saved.
 */
final class UpdateShopImage
{
    public function __construct(private readonly ImageProcessor $images) {}

    public function handle(Shop $shop, ImageVariant $variant, ?UploadedFile $file): Shop
    {
        $column = match ($variant) {
            ImageVariant::Logo => 'logo_path',
            ImageVariant::Cover => 'cover_path',
            default => throw new InvalidArgumentException("Variant [{$variant->value}] is not a shop image."),
        };

        $old = $shop->getAttribute($column);
        $new = $file === null ? null : $this->images->store($file, self::directory($shop, $variant->value), $variant);

        $shop->forceFill([$column => $new])->save();

        if (is_string($old) && $old !== $new) {
            $this->images->delete($old);
        }

        return $shop;
    }

    public static function directory(Shop $shop, string $area): string
    {
        return 'shops/'.strtolower($shop->ulid).'/'.$area;
    }
}
