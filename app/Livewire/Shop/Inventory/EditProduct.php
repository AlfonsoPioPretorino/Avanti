<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Inventory;

use App\Actions\Inventory\CreateProduct;
use App\Actions\Inventory\DeleteProduct;
use App\Actions\Inventory\UpdateProduct;
use App\Actions\Service\ServiceInput;
use App\Livewire\Shop\Inventory\Concerns\ActsAsUser;
use App\Models\Product;
use App\Models\Shop;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Create (/magazzino/nuovo) and edit (/magazzino/{product}/modifica) a product, owners only. The
 * {product} binding is scoped to the shop; validation lives in ProductInput. The stock is changed on
 * the product page (load / recount), except the optional initial stock when creating.
 */
#[Layout('components.layouts.shop')]
class EditProduct extends Component
{
    use ActsAsUser;

    #[Locked]
    public Shop $shop;

    #[Locked]
    public ?string $productUlid = null;

    public string $name = '';

    public string $category = '';

    public string $sku = '';

    public string $barcode = '';

    public string $price = '';

    public string $cost = '';

    public string $vat_rate = ServiceInput::DEFAULT_VAT_RATE;

    public int|string $low_stock_threshold = '';

    public int|string $initial_stock = '';

    public bool $is_active = true;

    public function mount(Shop $shop, ?Product $product = null): void
    {
        $this->shop = $shop;

        if ($product === null) {
            $this->authorize('create', [Product::class, $shop]);

            return;
        }

        $this->authorize('update', $product);

        $this->productUlid = $product->ulid;
        $this->name = $product->name;
        $this->category = (string) $product->category;
        $this->sku = (string) $product->sku;
        $this->barcode = (string) $product->barcode;
        $this->price = self::euroInput($product->price_cents);
        $this->cost = $product->cost_cents === null ? '' : self::euroInput($product->cost_cents);
        $this->vat_rate = $product->vat_rate;
        $this->low_stock_threshold = $product->low_stock_threshold ?? '';
        $this->is_active = $product->is_active;
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function vatOptions(): array
    {
        return collect(ServiceInput::VAT_RATES)
            ->mapWithKeys(fn (string $rate): array => [$rate => __('services.vat_option', ['rate' => rtrim(rtrim(str_replace('.', ',', $rate), '0'), ',')])])
            ->all();
    }

    /**
     * Existing categories of the shop, suggested while typing.
     *
     * @return list<string>
     */
    #[Computed]
    public function categorySuggestions(): array
    {
        return $this->shop->products()->whereNotNull('category')->distinct()->orderBy('category')->limit(50)
            ->pluck('category')->map(fn (mixed $category): string => (string) $category)->values()->all();
    }

    public function save(CreateProduct $create, UpdateProduct $update): void
    {
        $input = [
            'name' => $this->name,
            'category' => $this->category,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'price' => $this->price,
            'cost' => $this->cost,
            'vat_rate' => $this->vat_rate,
            'low_stock_threshold' => $this->low_stock_threshold,
            'is_active' => $this->is_active,
        ];

        if ($this->productUlid === null) {
            $this->authorize('create', [Product::class, $this->shop]);
            $product = $create->handle($this->shop, $input + ['initial_stock' => $this->initial_stock], $this->actor());
            $message = __('inventory.toast.created');
        } else {
            $product = $this->findProduct();
            $this->authorize('update', $product);
            $update->handle($product, $input);
            $message = __('inventory.toast.updated');
        }

        session()->flash('toast', ['type' => 'success', 'message' => $message]);
        $this->redirectRoute('shop.inventory.show', ['shop' => $this->shop->slug, 'product' => $product->ulid]);
    }

    public function delete(DeleteProduct $action): void
    {
        if ($this->productUlid === null) {
            return;
        }

        $product = $this->findProduct();
        $this->authorize('delete', $product);

        $action->handle($product);

        session()->flash('toast', ['type' => 'success', 'message' => __('inventory.toast.deleted')]);
        $this->redirectRoute('shop.inventory.index', ['shop' => $this->shop->slug]);
    }

    public function render(): View
    {
        $title = $this->productUlid === null ? __('inventory.form.create_title') : __('inventory.form.edit_title');

        return view('livewire.shop.inventory.edit', ['title' => $title])
            ->layoutData([
                'title' => $title,
                'shopName' => $this->shop->name,
            ]);
    }

    private function findProduct(): Product
    {
        return $this->shop->products()->where('ulid', $this->productUlid)->firstOrFail();
    }

    /**
     * Cents → input text without the currency symbol, e.g. 1250 → "12,50".
     */
    private static function euroInput(int $cents): string
    {
        return trim(str_replace('€', '', Money::format($cents)));
    }
}
