<?php

declare(strict_types=1);

use App\Models\Shop;

/*
| Map on the public shop page /s/{slug} (Leaflet + OSM tiles, App\Domain\Discovery\PublicShopProfile::mapConfig).
*/

it('shows the map, the attribution and directions for a located shop', function () {
    config(['geo.tiles.url' => 'https://tiles.example/{z}/{x}/{y}.png']);
    $shop = Shop::factory()->published()->located(45.4517, 9.1691)->create(['name' => 'Barberia del Naviglio']);

    $response = $this->get(route('shops.show', $shop))->assertOk();

    $response->assertSee(__('maps.shop.title'))
        ->assertSee('data-shop-map', false)
        ->assertSee('x-intersect.once', false)                    // tiles load only when the map is seen
        ->assertSee('tiles.example', false)
        ->assertSee('OpenStreetMap', false)
        ->assertSee('https://www.google.com/maps/dir/?api=1&amp;destination=45.4517,9.1691', false)
        ->assertSee('mlat=45.4517&amp;mlon=9.1691', false);

    preg_match('#<script type="application/ld\+json">(.+?)</script>#s', (string) $response->getContent(), $match);
    expect(json_decode($match[1], true)['geo'])->toBe(['@type' => 'GeoCoordinates', 'latitude' => 45.4517, 'longitude' => 9.1691]);
});

it('shows no map for a shop that is not located yet', function () {
    $shop = Shop::factory()->published()->create();

    $response = $this->get(route('shops.show', $shop))->assertOk()->assertDontSee('data-shop-map', false);

    preg_match('#<script type="application/ld\+json">(.+?)</script>#s', (string) $response->getContent(), $match);
    expect(json_decode($match[1], true))->not->toHaveKey('geo');
});
