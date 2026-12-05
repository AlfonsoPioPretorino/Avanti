<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Discovery\NextFreeSlot;
use App\Domain\Discovery\SearchArea;
use App\Domain\Discovery\ShopSearch;
use App\Domain\Geo\CityLocator;
use App\Domain\Geo\Coordinates;
use App\Domain\Geo\Distance;
use App\Domain\Geo\MapBounds;
use App\Domain\Geo\MapTiles;
use App\Domain\Media\ImageProcessor;
use App\Domain\Ratings\RatingSummary;
use App\Models\Category;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Json;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * `/cerca` (route `search`) and `/categorie/{slug}` (route `categories.show`, category fixed):
 * public shop search with the state in the query string (`q`, `citta`, `categoria`, `raggio`, `ordine`, `pagina`).
 *
 * "Near" searches (App\Domain\Discovery\SearchArea):
 * - "Vicino a me": the browser position (opt-in, rounded to ~100 m by the browser and again here) lives
 *   only in this component's state: never in the URL, the session, the database or the logs;
 * - a typed city + `raggio` (km): shops around the city centre (geocoded, cached).
 *
 * Map of the results (docs/08-MAP-SEARCH.md): pins and pin cards come from the JSON methods mapPins()
 * and mapCard() (no re-render, rate limited per IP). "Cerca in quest'area" (searchArea()) puts the
 * visible box in the URL (`area`), replacing the city, the radius and "Vicino a me"; the position of
 * "Vicino a me" itself never reaches the URL.
 */
class Search extends Component
{
    use WithPagination;

    public const int PER_PAGE = 12;

    #[Url(as: 'q', except: '')]
    public string $q = '';

    #[Url(as: 'citta', except: '')]
    public string $citta = '';

    #[Url(as: 'categoria', except: '')]
    public string $categoria = '';

    /** Radius in km; 0 = city-name filter only (no "near" search around the typed city). */
    #[Url(as: 'raggio', except: 0)]
    public int $raggio = 0;

    /** '' = by name (nearest first in a distance search), 'voto' = "Più votati" (ShopSearch::SORTS). */
    #[Url(as: 'ordine', except: '')]
    public string $ordine = '';

    /** Map area "south,west,north,east" (MapBounds), set by searchArea() only; validated on every render. */
    #[Url(as: 'area', except: '', history: true)]
    public string $mapArea = '';

    /** Visitor position (rounded), set by locate() only. Deliberately not in the URL. */
    #[Locked]
    public ?float $lat = null;

    #[Locked]
    public ?float $lng = null;

    /** Set on the category page: the category filter is part of the URL path, not of the form. */
    #[Locked]
    public ?string $fixedCategory = null;

    public function mount(?Category $category = null): void
    {
        if ($category !== null && $category->exists) {
            $this->fixedCategory = $category->slug;
            $this->categoria = '';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['q', 'citta', 'categoria', 'raggio', 'ordine'], true)) {
            $this->resetPage();
        }

        // Typing a city replaces "Vicino a me".
        if ($property === 'citta' && ShopSearch::clean($this->citta) !== null) {
            $this->reset('lat', 'lng');
        }

        // A new city or radius replaces the map area.
        if (in_array($property, ['citta', 'raggio'], true)) {
            $this->reset('mapArea');
        }
    }

    /**
     * "Cerca in quest'area": the box the visitor moved the map to by hand. Replaces the city, the
     * radius and "Vicino a me"; text and category still apply.
     */
    public function searchArea(mixed $south, mixed $west, mixed $north, mixed $east): void
    {
        $bounds = MapBounds::tryFrom($south, $west, $north, $east);

        if ($bounds === null) {
            $this->dispatch('toast', type: 'error', message: __('maps.search_map.invalid_area'));

            return;
        }

        $this->mapArea = $bounds->toString();
        $this->reset('citta', 'raggio', 'lat', 'lng');
        $this->resetPage();
    }

    public function clearArea(): void
    {
        $this->reset('mapArea');
        $this->resetPage();
    }

    /**
     * Pins for the current filters (located shops only, capped).
     *
     * @return array{pins: list<array{slug: string, name: string, lat: float, lng: float}>, capped: bool, limited: bool}
     */
    #[Json]
    public function mapPins(): array
    {
        if (! $this->allowMapRequest()) {
            return ['pins' => [], 'capped' => false, 'limited' => true];
        }

        // #[Json] methods are called without dependency injection: resolve services here.
        [$bounds, $area] = $this->place(app(CityLocator::class));

        return app(ShopSearch::class)->pins($this->q, $this->citta, $this->fixedCategory ?? $this->categoria, $area, $bounds, (int) config('geo.search_map.max_pins')) + ['limited' => false];
    }

    /**
     * Card of a pin: a publicly visible shop only, with the next free slot computed now (cached 60 s).
     *
     * @return array<string, mixed>|null
     */
    #[Json]
    public function mapCard(mixed $slug): ?array
    {
        if (! is_string($slug) || ! $this->allowMapRequest()) {
            return null;
        }

        $shop = Shop::query()->publiclyVisible()
            ->where('slug', $slug)
            ->with(['category:id,name'])
            ->with(ShopSearch::bookableServices())
            ->first();

        if ($shop === null) {
            return null;
        }

        [$bounds, $area] = $this->place(app(CityLocator::class));
        $origin = $bounds?->centre() ?? $area?->origin;
        $position = Coordinates::tryFrom($shop->latitude, $shop->longitude);
        $slot = app(NextFreeSlot::class)->forShop($shop);

        return [
            'name' => $shop->name,
            'category' => $shop->category?->name,
            'city' => $shop->city,
            'logo' => app(ImageProcessor::class)->url($shop->logo_path),
            'initial' => mb_strtoupper(mb_substr($shop->name, 0, 1)),
            'distance' => $origin !== null && $position !== null ? Distance::label(Distance::km($origin, $position)) : null,
            'nextSlot' => $slot !== null
                ? __('search.next_slot.label').' '.NextFreeSlot::label($slot, $shop->timezone)
                : __('search.next_slot.none'),
            'rating' => RatingSummary::for($shop)->toArray(),
            'url' => route('shops.show', $shop),
            'bookUrl' => route('booking.create', $shop),
        ];
    }

    /** "Vicino a me": position from the browser geolocation API. Replaces the typed city. */
    public function locate(mixed $latitude, mixed $longitude): void
    {
        $position = Coordinates::tryFrom($latitude, $longitude);

        if ($position === null) {
            $this->dispatch('toast', type: 'error', message: __('maps.search.invalid'));

            return;
        }

        $position = $position->rounded(3);
        $this->lat = $position->latitude;
        $this->lng = $position->longitude;
        $this->citta = '';
        $this->mapArea = '';
        $this->raggio = SearchArea::radius($this->raggio);
        $this->resetPage();
    }

    public function forgetPosition(): void
    {
        $this->reset('lat', 'lng', 'raggio');
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'citta', 'categoria', 'raggio', 'lat', 'lng', 'mapArea');
        $this->resetPage();
    }

    public function render(ShopSearch $search, NextFreeSlot $nextFreeSlot, CityLocator $cityLocator): View
    {
        $categories = Category::query()->ordered()->get(['id', 'name', 'slug']);
        $categorySlug = $this->fixedCategory ?? $this->categoria;
        $category = $categories->firstWhere('slug', $categorySlug);
        [$bounds, $area] = $this->place($cityLocator);

        // A tampered `ordine` falls back to the default order.
        $this->ordine = in_array($this->ordine, ShopSearch::SORTS, true) ? $this->ordine : '';

        $shops = $search->query($this->q, $this->citta, $categorySlug, $area, $bounds, $this->ordine)
            ->with(ShopSearch::bookableServices())
            ->paginate(self::PER_PAGE, pageName: 'pagina');

        // The map (wire:ignore) reloads its pins when the filters change; the page alone does not.
        $map = $this->mapState($bounds, $area, $categorySlug);
        $this->dispatch('search-map', state: $map);

        return view('livewire.public.search', [
            'shops' => $shops,
            'categories' => $categories,
            'category' => $category,
            'nextSlots' => $nextFreeSlot->forShops($shops->items()),
            'area' => $area,
            'bounds' => $bounds,
            'map' => $map,
            'tiles' => MapTiles::config(),
            'italy' => MapTiles::ITALY,
            'minAreaZoom' => (int) config('geo.search_map.min_zoom'),
            'cityNotFound' => $area === null && $this->raggio > 0 && $this->lat === null && ShopSearch::clean($this->citta) !== null,
            'radiusOptions' => config('geo.radius_options'),
            'hasFilters' => ShopSearch::clean($this->q) !== null || ShopSearch::clean($this->citta) !== null || ($this->fixedCategory === null && $this->categoria !== '') || $area !== null || $bounds !== null,
        ])->layoutData($this->layoutData($category));
    }

    /**
     * The place filter: a valid map area wins (a tampered `area` is dropped), else "near" (position or city + radius).
     *
     * @return array{0: ?MapBounds, 1: ?SearchArea}
     */
    private function place(CityLocator $cityLocator): array
    {
        $bounds = MapBounds::fromString($this->mapArea);

        if ($bounds === null) {
            $this->mapArea = '';

            return [null, $this->area($cityLocator)];
        }

        // The area replaces the other place filters (e.g. a shared link that also carries `citta`).
        $this->mapArea = $bounds->toString();
        $this->reset('citta', 'raggio', 'lat', 'lng');

        return [$bounds, null];
    }

    /**
     * What the map needs to place itself; `key` changes only when the filters do (not with the page).
     *
     * @return array<string, mixed>
     */
    private function mapState(?MapBounds $bounds, ?SearchArea $area, string $categorySlug): array
    {
        $state = match (true) {
            $bounds !== null => ['mode' => 'area', 'bounds' => $bounds->toArray()],
            $area !== null => ['mode' => 'near', 'origin' => ['lat' => $area->origin->latitude, 'lng' => $area->origin->longitude], 'radiusKm' => $area->radiusKm],
            default => ['mode' => 'all'],
        };

        $filters = [ShopSearch::clean($this->q), $area === null && $bounds === null ? ShopSearch::clean($this->citta) : null, $categorySlug, $state];

        return $state + ['key' => md5((string) json_encode($filters))];
    }

    /** Pins and cards share one limiter per IP: the map must not become a scraping endpoint. */
    private function allowMapRequest(): bool
    {
        $key = 'search-map:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, (int) config('geo.search_map.requests_per_minute'))) {
            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }

    private function area(CityLocator $cityLocator): ?SearchArea
    {
        // A tampered `raggio` falls back to "city only" (or to the default radius around the position).
        if (! in_array($this->raggio, (array) config('geo.radius_options'), true)) {
            $this->raggio = 0;
        }

        $position = Coordinates::tryFrom($this->lat, $this->lng);

        if ($position !== null) {
            $this->raggio = SearchArea::radius($this->raggio);

            return SearchArea::aroundPosition($position, $this->raggio);
        }

        if ($this->raggio > 0 && ShopSearch::clean($this->citta) !== null) {
            return SearchArea::aroundCity($this->citta, $this->raggio, $cityLocator);
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function layoutData(?Category $category): array
    {
        if ($this->fixedCategory !== null && $category !== null) {
            return [
                'title' => __('search.category_page.title', ['category' => $category->name]),
                'description' => __('search.category_page.description', ['category' => mb_strtolower($category->name)]),
                'canonical' => route('categories.show', $category->slug),
            ];
        }

        return [
            'title' => __('search.title'),
            'description' => __('search.meta_description'),
            'canonical' => route('search'),
        ];
    }
}
