<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Inventory;

use App\Actions\Inventory\AdjustStock;
use App\Actions\Inventory\LoadStock;
use App\Livewire\Shop\Inventory\Concerns\ActsAsUser;
use App\Models\Product;
use App\Models\Shop;
use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /gestione/{shop}/magazzino/{product}: product summary, "Carico" (goods received) and "Rettifica"
 * (recount) forms and the stock movement history, newest first. Owners only (ProductPolicy::view).
 *
 * @property-read Product $product
 * @property-read LengthAwarePaginator<int, StockMovement> $movements
 */
#[Layout('components.layouts.shop')]
class ShowProduct extends Component
{
    use ActsAsUser;
    use WithPagination;

    public const int PER_PAGE = 25;

    #[Locked]
    public Shop $shop;

    #[Locked]
    public string $productUlid;

    public int|string $load_quantity = '';

    public string $load_unit_cost = '';

    public string $load_note = '';

    public int|string $counted = '';

    public string $adjust_note = '';

    public function mount(Shop $shop, Product $product): void
    {
        $this->authorize('view', $product);

        $this->shop = $shop;
        $this->productUlid = $product->ulid;
    }

    #[Computed]
    public function product(): Product
    {
        return $this->shop->products()->where('ulid', $this->productUlid)->firstOrFail();
    }

    /**
     * @return LengthAwarePaginator<int, StockMovement>
     */
    #[Computed]
    public function movements(): LengthAwarePaginator
    {
        return StockMovement::query()->withoutGlobalScopes()
            ->where('shop_id', $this->shop->id)
            ->where('product_id', $this->product->id)
            ->with(['createdBy', 'saleItem.sale'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, pageName: 'pagina');
    }

    public function loadStock(LoadStock $action): void
    {
        $product = $this->product;
        $this->authorize('manageStock', $product);

        $this->withErrorPrefix('load', fn () => $action->handle($product, [
            'quantity' => $this->load_quantity,
            'unit_cost' => $this->load_unit_cost,
            'note' => $this->load_note,
        ], $this->actor()));

        $this->reset('load_quantity', 'load_unit_cost', 'load_note');
        $this->afterStockChange(__('inventory.toast.loaded'));
    }

    public function adjustStock(AdjustStock $action): void
    {
        $product = $this->product;
        $this->authorize('manageStock', $product);

        $this->withErrorPrefix('adjust', fn () => $action->handle($product, [
            'counted' => $this->counted,
            'note' => $this->adjust_note,
        ], $this->actor()));

        $this->reset('counted', 'adjust_note');
        $this->afterStockChange(__('inventory.toast.adjusted'));
    }

    public function render(): View
    {
        return view('livewire.shop.inventory.show')
            ->layoutData([
                'title' => $this->product->name,
                'shopName' => $this->shop->name,
            ]);
    }

    /**
     * Both forms have a `note` field: their errors are keyed `load.*` / `adjust.*` so each form shows its own.
     */
    private function withErrorPrefix(string $prefix, callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $messages[$prefix.'.'.$key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    private function afterStockChange(string $message): void
    {
        unset($this->product, $this->movements);
        $this->resetPage('pagina');
        $this->dispatch('close-modal', 'load-stock');
        $this->dispatch('close-modal', 'adjust-stock');
        $this->dispatch('toast', type: 'success', message: $message);
    }
}
