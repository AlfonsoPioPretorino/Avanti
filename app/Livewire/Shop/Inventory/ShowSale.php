<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Inventory;

use App\Actions\Inventory\ReturnSaleItem;
use App\Livewire\Shop\Inventory\Concerns\ActsAsUser;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * /gestione/{shop}/vendite/{sale}: sale detail (lines with the snapshot taken at sale time, customer,
 * appointment, seller) and, for owners, returns per line (SalePolicy::returnItems).
 *
 * @property-read Sale $sale
 */
#[Layout('components.layouts.shop')]
class ShowSale extends Component
{
    use ActsAsUser;

    #[Locked]
    public Shop $shop;

    #[Locked]
    public string $saleUlid;

    #[Locked]
    public ?int $returningItemId = null;

    public int|string $return_quantity = 1;

    public string $return_note = '';

    public function mount(Shop $shop, Sale $sale): void
    {
        $this->authorize('view', $sale);

        $this->shop = $shop;
        $this->saleUlid = $sale->ulid;
    }

    #[Computed]
    public function sale(): Sale
    {
        return $this->shop->sales()
            ->where('ulid', $this->saleUlid)
            ->with(['items' => fn ($query) => $query->orderBy('id'), 'customer', 'seller', 'appointment'])
            ->firstOrFail();
    }

    #[Computed]
    public function canReturn(): bool
    {
        return Gate::allows('returnItems', $this->sale);
    }

    public function startReturn(int $itemId): void
    {
        $item = $this->findItem($itemId);
        $this->authorize('returnItems', $this->sale);

        $this->returningItemId = $item->id;
        $this->return_quantity = 1;
        $this->return_note = '';
        $this->resetValidation();
    }

    public function cancelReturn(): void
    {
        $this->reset('returningItemId', 'return_quantity', 'return_note');
        $this->resetValidation();
    }

    public function confirmReturn(ReturnSaleItem $action): void
    {
        if ($this->returningItemId === null) {
            return;
        }

        $item = $this->findItem($this->returningItemId);
        $this->authorize('returnItems', $this->sale);

        $action->handle($item, ['quantity' => $this->return_quantity, 'note' => $this->return_note], $this->actor());

        $this->cancelReturn();
        unset($this->sale);
        $this->dispatch('toast', type: 'success', message: __('inventory.toast.returned'));
    }

    public function render(): View
    {
        return view('livewire.shop.inventory.sale')
            ->layoutData([
                'title' => __('inventory.sale.title'),
                'shopName' => $this->shop->name,
            ]);
    }

    /** A line of THIS sale (ids from the client are never trusted). */
    private function findItem(int $itemId): SaleItem
    {
        $item = $this->sale->items->firstWhere('id', $itemId);

        abort_if(! $item instanceof SaleItem, 404);

        return $item;
    }
}
