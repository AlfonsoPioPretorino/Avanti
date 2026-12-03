<?php

declare(strict_types=1);

namespace App\Domain\Shop;

use App\Models\Shop;
use Illuminate\Support\Arr;

/**
 * Absolute URL of a shop's public page `/s/{slug}` (docs/01-PRODUCT-SPEC.md §4.3).
 *
 * The route itself arrives in Phase 4: everything that links to the public page (QR code, settings)
 * goes through here, so the URL format lives in one place. Slugs are printed on QR posters, so they
 * must never change once a shop is live.
 */
final class PublicUrl
{
    private function __construct() {}

    /**
     * @param  array<string, string|int>  $query
     */
    public static function for(Shop $shop, array $query = []): string
    {
        $url = url('/s/'.rawurlencode($shop->slug));

        return $query === [] ? $url : $url.'?'.Arr::query($query);
    }
}
