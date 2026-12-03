<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Models\ShopPhoto;

final class UpdateShopPhoto
{
    public function handle(ShopPhoto $photo, ?string $caption): ShopPhoto
    {
        $caption = $caption === null ? null : trim($caption);

        $photo->update(['caption' => $caption === '' ? null : $caption]);

        return $photo;
    }
}
