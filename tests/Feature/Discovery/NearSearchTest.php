<?php

declare(strict_types=1);

use App\Domain\Discovery\SearchArea;
use App\Domain\Discovery\ShopSearch;
use App\Domain\Geo\Coordinates;
use App\Domain\Geo\Distance;
use App\Livewire\Public\Search;
use App\Models\Category;
use App\Models\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
| "Vicino a me" and "around a city" on /cerca (App\Domain\Discovery\SearchArea, Distance::within).
| Reference points in Milan; distances computed with the same Haversine formula in PHP.
*/

const DUOMO = [45.4642, 9.1900];

beforeEach(function () {
    Cache::flush();
    $this->category = Category::factory()->create(['slug' => 'barbiere']);
    $make = fn (string $name, ?float $lat, ?float $lng, array $extra = []) => Shop::factory()->published()
        ->state(['latitude' => $lat, 'longitude' => $lng, 'category_id' => $this->category->id] + $extra)
        ->create(['name' => $name]);

    $this->brera = $make('Barberia Brera', 45.4720, 9.1880, ['city' => 'Milano']);              // ~0.9 km
    $this->navigli = $make('Barberia Navigli', 45.4517, 9.1691, ['city' => 'Milano']);          // ~2.1 km
    $this->monza = $make('Barberia Monza', 45.5845, 9.2744, ['city' => 'Monza']);               // ~15 km
    $this->bologna = $make('Barberia Bologna', 44.4942, 11.3349, ['city' => 'Bologna']);        // ~200 km
    $this->unlocated = $make('Barberia Senza Mappa', null, null, ['city' => 'Milano']);
    $this->draft = Shop::factory()->located(45.4650, 9.1910)->create(['name' => 'Barberia Bozza']);
});

it('sorts shops by distance from the visitor position within the radius', function () {
    Livewire::test(Search::class)
        ->call('locate', DUOMO[0], DUOMO[1])
        ->assertSet('raggio', 25)
        ->assertSeeInOrder(['Barberia Brera', 'Barberia Navigli', 'Barberia Monza'])
        ->assertDontSee('Barberia Bologna')
        ->assertDontSee('Barberia Senza Mappa')   // no coordinates: not in a distance search
        ->assertDontSee('Barberia Bozza')         // not publicly visible
        ->assertSee(Distance::label(Distance::km(new Coordinates(...DUOMO), new Coordinates(45.4517, 9.1691))))
        ->assertSee(__('maps.search.near_you'))
        ->set('raggio', 10)
        ->assertSee('Barberia Navigli')
        ->assertDontSee('Barberia Monza')
        ->set('raggio', 50)
        ->assertSee('Barberia Monza');
});

it('matches the PHP Haversine in SQL and excludes shops just outside the radius', function () {
    $area = SearchArea::aroundPosition(new Coordinates(...DUOMO), 5);
    $origin = $area->origin; // rounded to 3 decimals
    $results = app(ShopSearch::class)->query(null, null, null, $area)->get();

    expect($results->pluck('name')->all())->toBe(['Barberia Brera', 'Barberia Navigli']);

    foreach ($results as $shop) {
        expect((float) $shop->getAttribute('distance_km'))
            ->toEqualWithDelta(Distance::km($origin, new Coordinates((float) $shop->latitude, (float) $shop->longitude)), 0.001);
    }

    // Monza is ~15.6 km away: in at 25 km, out at 10 km.
    $monza = Distance::km($origin, new Coordinates(45.5845, 9.2744));
    expect($monza)->toBeGreaterThan(10)->toBeLessThan(25);
});

it('combines the distance with text and category filters', function () {
    Livewire::test(Search::class)
        ->set('q', 'navigli')
        ->call('locate', DUOMO[0], DUOMO[1])
        ->assertSee('Barberia Navigli')
        ->assertDontSee('Barberia Brera');
});

it('keeps the position out of the URL and rounds it', function () {
    $component = Livewire::test(Search::class)
        ->set('citta', 'Bologna')
        ->call('locate', 45.464213, 9.189987)
        ->assertSet('lat', 45.464)
        ->assertSet('lng', 9.19)
        ->assertSet('citta', '');   // the position replaces the typed city

    expect($component->effects['url'] ?? [])->not->toHaveKey('lat')->not->toHaveKey('lng');

    $component->call('forgetPosition')
        ->assertSet('lat', null)
        ->assertSee('Barberia Bologna')
        ->assertSee('Barberia Senza Mappa');
});

it('rejects an invalid or tampered position', function () {
    Livewire::test(Search::class)
        ->call('locate', 'abc', 9)
        ->assertDispatched('toast', type: 'error')
        ->assertSet('lat', null)
        ->call('locate', 120, 9)
        ->assertSet('lat', null)
        ->assertSee('Barberia Bologna');
});

it('does not let the client set the position directly', function () {
    Livewire::test(Search::class)->set('lat', 45.0);
})->throws(CannotUpdateLockedPropertyException::class);

it('searches around a typed city geocoded once and cached', function () {
    config(['geo.geocoder' => 'nominatim', 'geo.nominatim.url' => 'https://nominatim.test']);
    Http::fake(['nominatim.test/*' => Http::response([['lat' => '45.4642', 'lon' => '9.19']])]);

    $this->get(route('search', ['citta' => 'Milano', 'raggio' => 25]))
        ->assertOk()
        ->assertSeeInOrder(['Barberia Brera', 'Barberia Navigli', 'Barberia Monza'])  // Monza: neighbouring town
        ->assertDontSee('Barberia Bologna')
        ->assertSee('a 2,1 km');

    $this->get(route('search', ['citta' => 'milano', 'raggio' => 10]))->assertOk()->assertDontSee('Barberia Monza');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'city=Milano') && ! str_contains($request->url(), 'street='));
});

it('falls back to the city-name filter when the city cannot be located', function () {
    config(['geo.geocoder' => 'nominatim', 'geo.nominatim.url' => 'https://nominatim.test']);
    Http::fake(['nominatim.test/*' => Http::response('down', 503)]);

    $this->get(route('search', ['citta' => 'Milano', 'raggio' => 25]))
        ->assertOk()
        ->assertSee(__('maps.search.city_not_found', ['city' => 'Milano']), false)
        ->assertSee('Barberia Senza Mappa')
        ->assertDontSee('Barberia Monza');
});

it('keeps the plain city filter without a radius and ignores a tampered radius', function () {
    Http::fake();

    $this->get(route('search', ['citta' => 'Milano']))->assertOk()->assertSee('Barberia Senza Mappa')->assertDontSee('Barberia Monza');
    $this->get(route('search', ['citta' => 'Milano', 'raggio' => 7]))->assertOk()->assertSee('Barberia Senza Mappa')->assertDontSee('Barberia Monza');

    Http::assertNothingSent();
});

it('offers the opt-in "near me" button with a privacy note', function () {
    $this->get(route('search'))
        ->assertOk()
        ->assertSee(__('maps.search.near_me'))
        ->assertSee(__('maps.search.near_me_hint'));
});
