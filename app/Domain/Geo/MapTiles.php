<?php

declare(strict_types=1);

namespace App\Domain\Geo;

/** Tile layer settings handed to the Leaflet maps in the browser (resources/js/map.js). */
final class MapTiles
{
    /** Centre and zoom used when there is no pin yet: the whole of Italy. */
    public const array ITALY = ['lat' => 42.5, 'lng' => 12.5, 'zoom' => 5];

    /**
     * @return array{url: string, attribution: string, maxZoom: int}
     */
    public static function config(): array
    {
        return [
            'url' => (string) config('geo.tiles.url'),
            'attribution' => (string) config('geo.tiles.attribution'),
            'maxZoom' => (int) config('geo.tiles.max_zoom'),
        ];
    }
}
