<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Domain\Branding\AccentColor;
use App\Models\Shop;

/**
 * Stores the colour the owner chose (even if it fails contrast: AccentColor::effective() applies the fallback
 * when rendering, so a later contrast tweak needs no data change). Null resets to Avanti's colour.
 */
final class UpdateAccentColor
{
    public function handle(Shop $shop, ?string $hex): Shop
    {
        $shop->forceFill(['accent_color' => AccentColor::normalise($hex)])->save();

        return $shop;
    }
}
