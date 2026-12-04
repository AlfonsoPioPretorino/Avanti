<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Domain\Geo\Coordinates;
use App\Domain\Geo\ShopLocation;
use App\Enums\LocationSource;
use App\Models\Shop;

/**
 * The owner's map pin (settings → profile). `place()` stores a hand-placed pin, which the geocoder
 * then leaves alone until the address changes; `useAddress()` drops it and geocodes the address again.
 * Authorisation is the caller's job (SettingsPage::authorizeAction).
 */
final class UpdateShopLocation
{
    public function place(Shop $shop, Coordinates $coordinates): Shop
    {
        $shop->forceFill([
            'latitude' => round($coordinates->latitude, 7),
            'longitude' => round($coordinates->longitude, 7),
            'location_source' => LocationSource::Manual,
        ])->save();

        return $shop;
    }

    public function useAddress(Shop $shop): Shop
    {
        $shop->forceFill(['latitude' => null, 'longitude' => null, 'location_source' => null])->save();

        ShopLocation::queue($shop);

        return $shop;
    }
}
