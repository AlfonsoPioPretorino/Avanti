<?php

declare(strict_types=1);

namespace App\Domain\Geo;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * OpenStreetMap Nominatim (https://operations.osmfoundation.org/policies/nominatim/):
 * - at most 1 request per second for the whole app (RequestThrottle, shared through the cache);
 * - identifying User-Agent: generic "Avanti/1.0" plus the configured contact, never a personal address;
 * - no bulk/repeated queries: shops are geocoded only when their address changes, cities are cached.
 *
 * Structured query (street, postal code, city, country); when a street is given but not found, one
 * fallback query without the street (the pin lands on the town and the owner can adjust it).
 */
final class NominatimGeocoder implements Geocoder
{
    public const string THROTTLE_KEY = 'geo:nominatim';

    public function __construct(
        private readonly RequestThrottle $throttle,
        private readonly string $baseUrl,
        private readonly string $userAgent,
        private readonly int $timeout = 5,
        private readonly string $countries = 'it',
    ) {}

    public static function fromConfig(RequestThrottle $throttle): self
    {
        /** @var array{url: string, user_agent: string, contact: string|null, timeout: int, countries: string} $config */
        $config = config('geo.nominatim');
        $contact = trim((string) $config['contact']);

        return new self(
            throttle: $throttle,
            baseUrl: rtrim($config['url'], '/'),
            userAgent: $contact === '' ? $config['user_agent'] : "{$config['user_agent']} (+{$contact})",
            timeout: $config['timeout'],
            countries: $config['countries'],
        );
    }

    public function geocode(Address $address): ?Coordinates
    {
        if (! $address->isLocatable()) {
            return null;
        }

        $found = $this->search($address);

        if ($found === null && $address->street !== null) {
            $found = $this->search(new Address(null, $address->postalCode, $address->city, $address->province, $address->country));
        }

        return $found;
    }

    private function search(Address $address): ?Coordinates
    {
        if (! $this->throttle->acquire(self::THROTTLE_KEY)) {
            throw new GeocodingFailed('Nominatim: local rate limit reached');
        }

        $query = array_filter([
            'street' => $address->street,
            'postalcode' => $address->postalCode,
            'city' => $address->city,
            'countrycodes' => $this->countries,
            'format' => 'jsonv2',
            'limit' => 1,
            'addressdetails' => 0,
            'accept-language' => 'it',
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        try {
            $response = Http::baseUrl($this->baseUrl)
                ->withUserAgent($this->userAgent)
                ->acceptJson()
                ->timeout($this->timeout)
                ->get('/search', $query);
        } catch (ConnectionException $e) {
            throw new GeocodingFailed('Nominatim: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new GeocodingFailed('Nominatim: HTTP '.$response->status());
        }

        return self::firstResult($response);
    }

    private static function firstResult(Response $response): ?Coordinates
    {
        $results = $response->json();

        if (! is_array($results) || ! isset($results[0]) || ! is_array($results[0])) {
            return null;
        }

        return Coordinates::tryFrom($results[0]['lat'] ?? null, $results[0]['lon'] ?? null);
    }
}
