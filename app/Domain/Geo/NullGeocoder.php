<?php

declare(strict_types=1);

namespace App\Domain\Geo;

/** Geocoding turned off (`GEOCODER=null`, e.g. tests): nothing is ever found, no network. */
final class NullGeocoder implements Geocoder
{
    public function geocode(Address $address): ?Coordinates
    {
        return null;
    }
}
