<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Discovery\NextFreeSlot;
use App\Domain\Discovery\ShopSearch;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * `/cerca` (route `search`) and `/categorie/{slug}` (route `categories.show`, category fixed):
 * public shop search with the state in the query string (`q`, `citta`, `categoria`, `pagina`).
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
        if (in_array($property, ['q', 'citta', 'categoria'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('q', 'citta', 'categoria');
        $this->resetPage();
    }

    public function render(ShopSearch $search, NextFreeSlot $nextFreeSlot): View
    {
        $categories = Category::query()->ordered()->get(['id', 'name', 'slug']);
        $categorySlug = $this->fixedCategory ?? $this->categoria;
        $category = $categories->firstWhere('slug', $categorySlug);

        $shops = $search->query($this->q, $this->citta, $categorySlug)
            ->with(ShopSearch::bookableServices())
            ->paginate(self::PER_PAGE, pageName: 'pagina');

        return view('livewire.public.search', [
            'shops' => $shops,
            'categories' => $categories,
            'category' => $category,
            'nextSlots' => $nextFreeSlot->forShops($shops->items()),
            'hasFilters' => ShopSearch::clean($this->q) !== null || ShopSearch::clean($this->citta) !== null || ($this->fixedCategory === null && $this->categoria !== ''),
        ])->layoutData($this->layoutData($category));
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
