<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Geo\Address;
use App\Domain\Geo\Geocoder;
use App\Domain\Geo\GeocodingFailed;
use App\Enums\LocationSource;
use App\Models\Shop;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Geocodes a shop's address (queued by App\Domain\Geo\ShopLocation when the address changes).
 *
 * Skips when the address has changed again since (a newer job carries the new fingerprint) or when the
 * owner has placed the pin by hand meanwhile. Temporary geocoder failures are retried a few times with
 * a delay, then logged; the job never throws, so it cannot break the request that saved the shop even
 * on the `sync` queue.
 */
final class GeocodeShop implements ShouldQueue
{
    use Queueable;

    public const int MAX_ATTEMPTS = 3;

    /** Seconds before each retry. */
    public const array RETRY_DELAYS = [60, 600];

    public int $tries = self::MAX_ATTEMPTS;

    public function __construct(
        public readonly int $shopId,
        public readonly string $fingerprint,
    ) {}

    public function handle(Geocoder $geocoder): void
    {
        $shop = Shop::query()->find($this->shopId);

        if ($shop === null || $shop->getAttribute('location_source') === LocationSource::Manual) {
            return;
        }

        $address = Address::fromShop($shop);

        if ($address->fingerprint() !== $this->fingerprint) {
            return;
        }

        try {
            $coordinates = $geocoder->geocode($address);
        } catch (GeocodingFailed $e) {
            $this->retryLater($e);

            return;
        }

        if ($coordinates === null) {
            Log::info('Geocoding: address not found', ['shop_id' => $shop->id]);

            return;
        }

        // Plain update (no model events): the address is unchanged, and a manual pin placed meanwhile wins.
        Shop::query()
            ->whereKey($shop->id)
            ->where(fn ($query) => $query->whereNull('location_source')->orWhere('location_source', '!=', LocationSource::Manual->value))
            ->update([
                'latitude' => round($coordinates->latitude, 7),
                'longitude' => round($coordinates->longitude, 7),
                'location_source' => LocationSource::Geocoded->value,
            ]);
    }

    private function retryLater(GeocodingFailed $e): void
    {
        $attempt = $this->attempts();

        if ($this->job !== null && $attempt < self::MAX_ATTEMPTS) {
            $this->release(self::RETRY_DELAYS[$attempt - 1] ?? 600);

            return;
        }

        Log::warning('Geocoding failed', ['shop_id' => $this->shopId, 'error' => $e->getMessage()]);
    }
}
