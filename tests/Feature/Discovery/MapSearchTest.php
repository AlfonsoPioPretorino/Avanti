<?php

declare(strict_types=1);

use App\Domain\Geo\MapTiles;
use App\Livewire\Public\Search;
use App\Models\Category;
use App\Models\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| Map of the search results (docs/08-MAP-SEARCH.md): "Cerca in quest'area", pins, pin cards.
| Same reference shops as NearSearchTest (Milan).
*/

const MILAN_BOX = '45.44,9.15,45.49,9.21';   // Brera + Navigli, not Monza

beforeEach(function () {
    Cache::flush();
    RateLimiter::clear('search-map:127.0.0.1');
    $this->category = Category::factory()->create(['slug' => 'barbiere']);
    $this->other = Category::factory()->create(['slug' => 'estetica']);
    $make = fn (string $name, ?float $lat, ?float $lng, array $extra = []) => Shop::factory()->published()
        ->state($extra + ['latitude' => $lat, 'longitude' => $lng, 'category_id' => $this->category->id])
        ->create(['name' => $name]);

    $this->brera = $make('Barberia Brera', 45.4720, 9.1880, ['city' => 'Milano']);
    $this->navigli = $make('Barberia Navigli', 45.4517, 9.1691, ['city' => 'Milano']);
    $this->monza = $make('Barberia Monza', 45.5845, 9.2744, ['city' => 'Monza']);
    $this->bologna = $make('Barberia Bologna', 44.4942, 11.3349, ['city' => 'Bologna']);
    $this->unlocated = $make('Barberia Senza Mappa', null, null, ['city' => 'Milano']);
    $this->estetica = $make('Estetica Duomo', 45.4645, 9.1905, ['city' => 'Milano', 'category_id' => $this->other->id]);
    $this->draft = Shop::factory()->located(45.4650, 9.1910)->create(['name' => 'Barberia Bozza']);
});

/** @return array<string, mixed> */
function lastReturn(Testable $component): array
{
    $data = null;
    $component->assertReturned(function (mixed $value) use (&$data): bool {
        $data = $value;

        return true;
    });

    return (array) $data;
}

it('filters the list by the map area from the URL, nearest to the centre first', function () {
    $this->get(route('search', ['area' => MILAN_BOX]))
        ->assertOk()
        ->assertSeeInOrder(['Estetica Duomo', 'Barberia Brera', 'Barberia Navigli'])
        ->assertDontSee('Barberia Monza')
        ->assertDontSee('Barberia Bologna')
        ->assertDontSee('Barberia Senza Mappa')   // no pin: not in an area search
        ->assertDontSee('Barberia Bozza')         // not public
        ->assertSee(__('maps.search_map.in_area'))
        ->assertSee('data-distance', false);
});

it('combines the area with text and category, and replaces the city filter', function () {
    $this->get(route('search', ['area' => MILAN_BOX, 'categoria' => 'barbiere', 'citta' => 'Bologna']))
        ->assertOk()
        ->assertSee('Barberia Brera')
        ->assertDontSee('Estetica Duomo')
        ->assertDontSee('Barberia Bologna');

    Livewire::withQueryParams(['area' => MILAN_BOX, 'citta' => 'Bologna', 'raggio' => 25])->test(Search::class)
        ->assertSet('citta', '')
        ->assertSet('raggio', 0);

    $this->get(route('search', ['area' => MILAN_BOX, 'q' => 'navigli']))
        ->assertOk()
        ->assertSee('Barberia Navigli')
        ->assertDontSee('Barberia Brera');
});

it('ignores a tampered area', function (string $area) {
    Livewire::withQueryParams(['area' => $area])
        ->test(Search::class)
        ->assertSet('mapArea', '')
        ->assertSee('Barberia Bologna')
        ->assertSee('Barberia Senza Mappa')
        ->assertDontSee(__('maps.search_map.in_area'));
})->with([
    'garbage' => 'abc',
    'inverted' => '45.49,9.21,45.44,9.15',
    'outside Italy' => '48,2,49,3',
    'too large' => '38,7,46,16',
]);

it('searches the area the visitor moved the map to and puts it in the URL', function () {
    $component = Livewire::test(Search::class)
        ->set('citta', 'Milano')
        ->set('raggio', 10)
        ->call('searchArea', 45.44, 9.15, 45.49, 9.21)
        ->assertSet('mapArea', '45.44,9.15,45.49,9.21')
        ->assertSet('citta', '')
        ->assertSet('raggio', 0)
        ->assertSee('Barberia Brera')
        ->assertDontSee('Barberia Monza');

    // `mapArea` is the only map state with #[Url] (as `area`): the link reproduces the search.
    $this->get(route('search', ['area' => $component->get('mapArea')]))->assertOk()->assertSee('Barberia Brera')->assertDontSee('Barberia Monza');
});

it('rejects an invalid area search without changing the filters', function () {
    Livewire::test(Search::class)
        ->set('citta', 'Milano')
        ->call('searchArea', 'x', 9, 46, 10)
        ->assertDispatched('toast', type: 'error')
        ->assertSet('mapArea', '')
        ->assertSet('citta', 'Milano');
});

it('replaces the area with "Vicino a me" and never puts the position in the URL', function () {
    Livewire::withQueryParams(['area' => MILAN_BOX])
        ->test(Search::class)
        ->call('locate', 45.4642, 9.19)
        ->assertSet('mapArea', '')
        ->assertSet('lat', 45.464);

    // Only these properties are bound to the URL; the position (lat/lng) never is.
    $urlProperties = collect((new ReflectionClass(Search::class))->getProperties())
        ->filter(fn (ReflectionProperty $property): bool => $property->getAttributes(\Livewire\Attributes\Url::class) !== [])
        ->map->getName()->values()->all();
    expect($urlProperties)->toEqualCanonicalizing(['q', 'citta', 'categoria', 'raggio', 'ordine', 'mapArea']);
});

it('drops the area when a city or radius is chosen, or on clear', function () {
    Livewire::withQueryParams(['area' => MILAN_BOX])->test(Search::class)
        ->set('citta', 'Bologna')
        ->assertSet('mapArea', '')
        ->assertSee('Barberia Bologna');

    Livewire::withQueryParams(['area' => MILAN_BOX])->test(Search::class)
        ->call('clearArea')
        ->assertSet('mapArea', '')
        ->assertSee('Barberia Bologna');

    Livewire::withQueryParams(['area' => MILAN_BOX, 'q' => 'x'])->test(Search::class)
        ->call('clearFilters')
        ->assertSet('mapArea', '')
        ->assertSet('q', '');
});

it('returns compact pins for the current filters: located, public shops only', function () {
    $pins = lastReturn(Livewire::test(Search::class)->set('categoria', 'barbiere')->call('mapPins'));

    expect($pins['capped'])->toBeFalse()
        ->and($pins['limited'])->toBeFalse()
        ->and(collect($pins['pins'])->pluck('name')->all())
        ->toBe(['Barberia Bologna', 'Barberia Brera', 'Barberia Monza', 'Barberia Navigli'])   // by name, no unlocated/draft/other category
        ->and($pins['pins'][0])->toBe(['slug' => $this->bologna->slug, 'name' => 'Barberia Bologna', 'lat' => 44.4942, 'lng' => 11.3349]);
});

it('orders area pins by distance from the centre and caps them', function () {
    config(['geo.search_map.max_pins' => 2]);

    $pins = lastReturn(Livewire::withQueryParams(['area' => MILAN_BOX])->test(Search::class)->call('mapPins'));

    expect(collect($pins['pins'])->pluck('name')->all())->toBe(['Estetica Duomo', 'Barberia Brera'])
        ->and($pins['capped'])->toBeTrue();
});

it('returns the pins of a "Vicino a me" search within the radius only', function () {
    $pins = lastReturn(Livewire::test(Search::class)->call('locate', 45.4642, 9.19)->set('raggio', 10)->call('mapPins'));

    expect(collect($pins['pins'])->pluck('name')->all())->toBe(['Estetica Duomo', 'Barberia Brera', 'Barberia Navigli']);
});

it('rate limits the map requests per IP', function () {
    config(['geo.search_map.requests_per_minute' => 2]);
    $component = Livewire::test(Search::class);

    expect(lastReturn($component->call('mapPins'))['limited'])->toBeFalse()
        ->and(lastReturn($component->call('mapPins'))['limited'])->toBeFalse()
        ->and(lastReturn($component->call('mapPins'))['limited'])->toBeTrue();

    $component->call('mapCard', $this->brera->slug)->assertReturned(null);
});

it('returns the card of a public shop with the distance from the area centre', function () {
    $card = lastReturn(Livewire::withQueryParams(['area' => MILAN_BOX])->test(Search::class)->call('mapCard', $this->brera->slug));

    expect($card)
        ->toMatchArray([
            'name' => 'Barberia Brera',
            'city' => 'Milano',
            'url' => route('shops.show', $this->brera),
            'bookUrl' => route('booking.create', $this->brera),
            'nextSlot' => __('search.next_slot.none'),   // no bookable service in this fixture
        ])
        ->and($card['distance'])->toStartWith('a ');

    expect(lastReturn(Livewire::withQueryParams([])->test(Search::class)->call('mapCard', $this->brera->slug))['distance'])->toBeNull();
});

it('returns no card for a draft, unknown or malformed shop', function (mixed $slug) {
    Livewire::test(Search::class)->call('mapCard', $slug === 'draft' ? $this->draft->slug : $slug)->assertReturned(null);
})->with(['draft', 'non-esiste', 123]);

it('announces filter changes to the map but not page changes', function () {
    Shop::factory()->count(12)->published()->located(45.47, 9.19)->create(['category_id' => $this->category->id]);

    $component = Livewire::test(Search::class);
    $key = fn () => collect($component->effects['dispatches'] ?? [])->firstWhere('name', 'search-map')['params']['state']['key'] ?? null;
    $first = $key();

    $component->call('nextPage', 'pagina');
    expect($key())->toBe($first);

    $component->set('q', 'brera');
    expect($key())->not->toBe($first);

    $component->call('searchArea', 45.44, 9.15, 45.49, 9.21);
    expect(collect($component->effects['dispatches'])->firstWhere('name', 'search-map')['params']['state'])
        ->toMatchArray(['mode' => 'area', 'bounds' => ['south' => 45.44, 'west' => 9.15, 'north' => 45.49, 'east' => 9.21]]);
});

it('shows the map and the list/map toggle on search and category pages', function () {
    $this->get(route('search'))->assertOk()
        ->assertSee('data-search-map', false)
        ->assertSee(__('maps.search_map.list'))
        ->assertSee(__('maps.search_map.map'));

    $this->get(route('categories.show', 'barbiere'))->assertOk()->assertSee('data-search-map', false);
});

it('falls back to OSM raster tiles for an unknown tile driver', function () {
    config(['geo.tiles.driver' => 'paid-provider']);
    expect(MapTiles::config()['driver'])->toBe('osm');

    config(['geo.tiles.driver' => 'pmtiles', 'geo.tiles.url' => '/tiles/italy.pmtiles']);
    expect(MapTiles::config())->toMatchArray(['driver' => 'pmtiles', 'url' => '/tiles/italy.pmtiles']);
});
