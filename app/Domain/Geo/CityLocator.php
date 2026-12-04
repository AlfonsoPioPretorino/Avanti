<?php

declare(strict_types=1);

namespace App\Domain\Geo;

use Illuminate\Support\Facades\Cache;

/**
 * Centre of a typed city, used as the origin of "around this city" searches. Answers (found or not)
 * are cached for `geo.city_cache_days`; a temporary geocoder failure is not cached and yields null
 * (the search then falls back to the plain city-name filter).
 */
final readonly class CityLocator
{
    public function __construct(private Geocoder $geocoder) {}

    public function locate(string $city): ?Coordinates
    {
        $city = trim(preg_replace('/\s+/u', ' ', $city) ?? '');

        if (mb_strlen($city) < 2) {
            return null;
        }

        $key = 'geo:city:'.sha1(mb_strtolower($city));
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached === [] ? null : Coordinates::tryFrom($cached[0] ?? null, $cached[1] ?? null);
        }

        try {
            $found = $this->geocoder->geocode(Address::city($city));
        } catch (GeocodingFailed) {
            return null;
        }

        Cache::put($key, $found === null ? [] : [$found->latitude, $found->longitude], now()->addDays((int) config('geo.city_cache_days')));

        return $found;
    }
}
