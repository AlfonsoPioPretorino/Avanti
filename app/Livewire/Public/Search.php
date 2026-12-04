<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Discovery\NextFreeSlot;
use App\Domain\Discovery\SearchArea;
use App\Domain\Discovery\ShopSearch;
use App\Domain\Geo\CityLocator;
use App\Domain\Geo\Coordinates;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * `/cerca` (route `search`) and `/categorie/{slug}` (route `categories.show`, category fixed):
 * public shop search with the state in the query string (`q`, `citta`, `categoria`, `raggio`, `pagina`).
 *
 * "Near" searches (App\Domain\Discovery\SearchArea):
 * - "Vicino a me": the browser position (opt-in, rounded to ~100 m by the browser and again here) lives
 *   only in this component's state: never in the URL, the session, the database or the logs;
 * - a typed city + `raggio` (km): shops around the city centre (geocoded, cached).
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
        if (in_array($property, ['q', 'citta', 'categoria', 'raggio'], true)) {
            $this->resetPage();
        }

        // Typing a city replaces "Vicino a me".
        if ($property === 'citta' && ShopSearch::clean($this->citta) !== null) {
            $this->reset('lat', 'lng');
        }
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
        $this->reset('q', 'citta', 'categoria', 'raggio', 'lat', 'lng');
        $this->resetPage();
    }

    public function render(ShopSearch $search, NextFreeSlot $nextFreeSlot, CityLocator $cityLocator): View
    {
        $categories = Category::query()->ordered()->get(['id', 'name', 'slug']);
        $categorySlug = $this->fixedCategory ?? $this->categoria;
        $category = $categories->firstWhere('slug', $categorySlug);
        $area = $this->area($cityLocator);

        $shops = $search->query($this->q, $this->citta, $categorySlug, $area)
            ->with(ShopSearch::bookableServices())
            ->paginate(self::PER_PAGE, pageName: 'pagina');

        return view('livewire.public.search', [
            'shops' => $shops,
            'categories' => $categories,
            'category' => $category,
            'nextSlots' => $nextFreeSlot->forShops($shops->items()),
            'area' => $area,
            'cityNotFound' => $area === null && $this->raggio > 0 && $this->lat === null && ShopSearch::clean($this->citta) !== null,
            'radiusOptions' => config('geo.radius_options'),
            'hasFilters' => ShopSearch::clean($this->q) !== null || ShopSearch::clean($this->citta) !== null || ($this->fixedCategory === null && $this->categoria !== '') || $area !== null,
        ])->layoutData($this->layoutData($category));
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
