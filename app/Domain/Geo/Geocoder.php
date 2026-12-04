<?php

declare(strict_types=1);

namespace App\Domain\Geo;

/**
 * Address → coordinates. Bound in AppServiceProvider from `config('geo.geocoder')`
 * (NominatimGeocoder or NullGeocoder); swap the binding to change provider.
 */
interface Geocoder
{
    /**
     * @return Coordinates|null null when the address is not found
     *
     * @throws GeocodingFailed when the service cannot answer right now (network, HTTP error, rate limit):
     *                         the caller may retry later
     */
    public function geocode(Address $address): ?Coordinates;
}
