<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Inventory;

use App\Livewire\Shop\Concerns\ResolvesCurrentMembership;
use App\Models\Sale;
use App\Models\Shop;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /gestione/{shop}/vendite: recorded product sales, newest first, 25 per page. Owners see every sale,
 * staff only their own (Sale::visibleTo). Reports by period/product/staff are a later roadmap item.
 */
#[Layout('components.layouts.shop')]
class SaleIndex extends Component
{
    use ResolvesCurrentMembership;
    use WithPagination;

    public const int PER_PAGE = 25;

    #[Locked]
    public Shop $shop;

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAny', [Sale::class, $shop]);

        $this->shop = $shop;
    }

    /**
     * @return LengthAwarePaginator<int, Sale>
     */
    #[Computed]
    public function sales(): LengthAwarePaginator
    {
        return $this->shop->sales()
            ->visibleTo($this->currentMembership())
            ->with(['customer', 'seller'])
            ->withSum('items as items_quantity', 'quantity')
            ->withSum('items as returned_quantity', 'returned_quantity')
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, pageName: 'pagina');
    }

    public function render(): View
    {
        return view('livewire.shop.inventory.sales')
            ->layoutData([
                'title' => __('inventory.sales.title'),
                'shopName' => $this->shop->name,
            ]);
    }
}
