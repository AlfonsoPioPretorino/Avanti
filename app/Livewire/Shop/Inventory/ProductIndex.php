<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Inventory;

use App\Domain\Inventory\LowStock;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /gestione/{shop}/magazzino: products with price and stock, low-stock alert and filter (`?scorte=basse`),
 * search by name, category, SKU or barcode. Every member may see it (they sell); the purchase cost
 * column and the product pages are for owners only (ProductPolicy).
 */
#[Layout('components.layouts.shop')]
class ProductIndex extends Component
{
    use WithPagination;

    public const int PER_PAGE = 25;

    public const string FILTER_LOW = 'basse';

    #[Locked]
    public Shop $shop;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'scorte', except: '')]
    public string $stock = '';

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAny', [Product::class, $shop]);

        $this->shop = $shop;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStock(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function canManage(): bool
    {
        return Gate::allows('create', [Product::class, $this->shop]);
    }

    #[Computed]
    public function canViewCost(): bool
    {
        return Gate::allows('viewCost', [Product::class, $this->shop]);
    }

    #[Computed]
    public function lowStock(): LowStock
    {
        return LowStock::for($this->shop);
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        return $this->shop->products()
            ->when($this->stock === self::FILTER_LOW, fn (Builder $query) => $query->lowStock())
            ->tap(fn (Builder $query) => $this->applySearch($query))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function applySearch(Builder $query): void
    {
        $term = trim(mb_substr($this->search, 0, 100));

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->where('name', 'like', $like)
            ->orWhere('category', 'like', $like)
            ->orWhere('sku', 'like', $like)
            ->orWhere('barcode', 'like', $like));
    }

    public function render(): View
    {
        return view('livewire.shop.inventory.index')
            ->layoutData([
                'title' => __('inventory.index.title'),
                'shopName' => $this->shop->name,
            ]);
    }
}
