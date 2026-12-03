<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Domain\Media\ImageProcessor;
use App\Models\ShopPhoto;

final class DeleteShopPhoto
{
    public function __construct(private readonly ImageProcessor $images) {}

    public function handle(ShopPhoto $photo): void
    {
        $path = $photo->path;

        $photo->delete();

        $this->images->delete($path);
    }
}
