<?php

declare(strict_types=1);

namespace App\Domain\Geo;

use App\Enums\LocationSource;
use App\Jobs\GeocodeShop;
use App\Models\Shop;

/**
 * Keeps a shop's map pin in step with its address, whatever saves it (settings, onboarding, admin panel,
 * seeders): hooked into the Shop model's `saving`/`saved` events.
 *
 * - address changed and no coordinates given in the same save → the old pin is cleared (it would point
 *   to the old place) and a GeocodeShop job is queued after commit;
 * - coordinates given explicitly (manual pin, seeders) → kept as they are.
 *
 * Geocoding runs on the queue, so a slow or failing geocoder never breaks saving.
 */
final class ShopLocation
{
    public static function saving(Shop $shop): void
    {
        if (! self::addressDirty($shop) || $shop->isDirty(['latitude', 'longitude'])) {
            return;
        }

        $shop->forceFill(['latitude' => null, 'longitude' => null, 'location_source' => null]);
    }

    public static function saved(Shop $shop): void
    {
        if (self::addressDirty($shop) && $shop->getAttribute('latitude') === null) {
            self::queue($shop);
        }
    }

    /** Queues a geocoding of the current address (no-op when geocoding is off or there is no address). */
    public static function queue(Shop $shop): void
    {
        $address = Address::fromShop($shop);

        if (! self::geocodingEnabled() || ! $address->isLocatable()) {
            return;
        }

        GeocodeShop::dispatch($shop->id, $address->fingerprint())->afterCommit();
    }

    /** `GEOCODER=null` (env() turns it into a real null) or empty: geocoding off. */
    public static function geocodingEnabled(): bool
    {
        return ! in_array(config('geo.geocoder'), [null, '', 'null'], true);
    }

    public static function source(Shop $shop): ?LocationSource
    {
        $source = $shop->getAttribute('location_source');

        return $source instanceof LocationSource ? $source : null;
    }

    public static function coordinates(Shop $shop): ?Coordinates
    {
        return Coordinates::tryFrom($shop->getAttribute('latitude'), $shop->getAttribute('longitude'));
    }

    private static function addressDirty(Shop $shop): bool
    {
        return $shop->isDirty(Address::SHOP_FIELDS);
    }
}
