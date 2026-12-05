<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Maps and geocoding (docs/02-ARCHITECTURE.md §9)
|--------------------------------------------------------------------------
|
| Geocoding turns a shop address into coordinates (queued job, never blocks saving) and a typed
| city into a search origin. Default provider: OpenStreetMap Nominatim, whose usage policy allows
| at most 1 request per second and requires an identifying User-Agent. Set GEOCODER=null to turn
| geocoding off (phpunit.xml does). Map tiles are loaded by the browser from `tiles.url`.
|
*/

return [

    // nominatim | null
    'geocoder' => env('GEOCODER', 'nominatim'),

    'nominatim' => [
        'url' => env('NOMINATIM_URL', 'https://nominatim.openstreetmap.org'),
        // Generic application name; a contact (site URL or a role mailbox, never a personal address) is appended when set.
        'user_agent' => env('NOMINATIM_USER_AGENT', 'Avanti/1.0'),
        'contact' => env('NOMINATIM_CONTACT'),
        'timeout' => (int) env('NOMINATIM_TIMEOUT', 5),
        // Results restricted to these countries (ISO 3166-1 alpha-2, comma separated).
        'countries' => env('NOMINATIM_COUNTRIES', 'it'),
    ],

    // Typed-city lookups in the public search are cached: the same few cities are searched over and over.
    'city_cache_days' => 30,

    // Maps stay free and on Leaflet (docs/08-MAP-SEARCH.md §7). `osm` = raster tiles from `url` (OSM standard
    // tiles: fine locally, not for production traffic); `pmtiles` = a self-hosted Protomaps extract (vector,
    // one file served by Nginx) drawn by protomaps-leaflet: set `url` to that file, e.g. /tiles/italy.pmtiles.
    'tiles' => [
        'driver' => env('MAP_TILES_DRIVER', 'osm'),
        'flavor' => env('MAP_TILES_FLAVOR', 'light'),
        'url' => env('MAP_TILES_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('MAP_TILES_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'),
        'max_zoom' => 19,
    ],

    // Map of the search results (docs/08-MAP-SEARCH.md): pins per request, smallest zoom for
    // "Cerca in quest'area", largest area (diagonal, km), map requests (pins + cards) per IP per minute.
    'search_map' => [
        'max_pins' => 300,
        'min_zoom' => 9,
        'max_area_km' => 400,
        'requests_per_minute' => 60,
    ],

    // "Near me" search: radius choices (km) and the default one.
    'radius_options' => [5, 10, 25, 50],
    'default_radius' => 25,
];
