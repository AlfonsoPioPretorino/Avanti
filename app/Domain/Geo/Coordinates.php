<?php

declare(strict_types=1);

namespace App\Domain\Geo;

use InvalidArgumentException;

/** WGS 84 point (degrees). */
final readonly class Coordinates
{
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
        if (! is_finite($latitude) || $latitude < -90 || $latitude > 90) {
            throw new InvalidArgumentException("Invalid latitude: {$latitude}");
        }

        if (! is_finite($longitude) || $longitude < -180 || $longitude > 180) {
            throw new InvalidArgumentException("Invalid longitude: {$longitude}");
        }
    }

    /** Null when either value is missing or out of range (e.g. untrusted client input). */
    public static function tryFrom(mixed $latitude, mixed $longitude): ?self
    {
        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }

        try {
            return new self((float) $latitude, (float) $longitude);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** 3 decimals ≈ 110 m: enough to sort by distance, without keeping a precise position. */
    public function rounded(int $decimals): self
    {
        return new self(round($this->latitude, $decimals), round($this->longitude, $decimals));
    }
}
