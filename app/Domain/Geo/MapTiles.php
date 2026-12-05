<?php

declare(strict_types=1);

namespace App\Domain\Geo;

/** Tile layer settings handed to the Leaflet maps in the browser (resources/js/map.js). */
final class MapTiles
{
    /** Centre and zoom used when there is no pin yet: the whole of Italy. */
    public const array ITALY = ['lat' => 42.5, 'lng' => 12.5, 'zoom' => 5];

    public const array DRIVERS = ['osm', 'pmtiles'];

    /**
     * `driver`: `osm` (raster tiles from `url`) or `pmtiles` (self-hosted Protomaps file at `url`, drawn by
     * protomaps-leaflet with `flavor`); anything else falls back to `osm`.
     *
     * @return array{driver: string, flavor: string, url: string, attribution: string, maxZoom: int}
     */
    public static function config(): array
    {
        $driver = (string) config('geo.tiles.driver');

        return [
            'driver' => in_array($driver, self::DRIVERS, true) ? $driver : 'osm',
            'flavor' => (string) config('geo.tiles.flavor'),
            'url' => (string) config('geo.tiles.url'),
            'attribution' => (string) config('geo.tiles.attribution'),
            'maxZoom' => (int) config('geo.tiles.max_zoom'),
        ];
    }
}
