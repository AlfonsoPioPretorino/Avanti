<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Geo\CityLocator;
use App\Domain\Geo\Coordinates;

/**
 * Origin + radius of a "near" search on `/cerca`: either the visitor's position (browser geolocation,
 * opt-in, rounded, never stored) or the centre of a typed city ("Dintorni di Milano").
 */
final readonly class SearchArea
{
    public function __construct(
        public Coordinates $origin,
        public int $radiusKm,
        public ?string $city = null,
    ) {}

    public static function aroundPosition(Coordinates $position, int $radiusKm): self
    {
        return new self($position->rounded(3), self::radius($radiusKm));
    }

    /** Null when the city cannot be located (the search falls back to the city-name filter). */
    public static function aroundCity(string $city, int $radiusKm, CityLocator $locator): ?self
    {
        $city = ShopSearch::clean($city);
        $centre = $city === null ? null : $locator->locate($city);

        return $centre === null ? null : new self($centre, self::radius($radiusKm), $city);
    }

    public function isAroundPosition(): bool
    {
        return $this->city === null;
    }

    /** One of the configured choices; anything else (e.g. a tampered URL) becomes the default. */
    public static function radius(int $km): int
    {
        /** @var list<int> $options */
        $options = config('geo.radius_options');

        return in_array($km, $options, true) ? $km : (int) config('geo.default_radius');
    }
}
