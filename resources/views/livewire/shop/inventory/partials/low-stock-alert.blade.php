{{--
    Low-stock alert (App\Domain\Inventory\LowStock): product list and shop dashboard. Renders nothing when no
    product is at or below its threshold. $linkProducts: names link to the product page (owners only).
--}}
@if (! $lowStock->isEmpty())
    <section data-test="low-stock-alert" aria-labelledby="low-stock-title"
             class="rounded-2xl bg-amber-50 px-5 py-4 ring-1 ring-amber-600/30 sm:px-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="low-stock-title" class="font-semibold text-amber-900">
                {{ trans_choice('inventory.low_stock.title', $lowStock->count, ['count' => $lowStock->count]) }}
            </h2>
            <a href="{{ route('shop.inventory.index', ['shop' => $shop, 'scorte' => 'basse']) }}"
               class="text-sm font-medium text-brand-700 hover:underline">{{ __('inventory.low_stock.see_all') }}</a>
        </div>
        <ul class="mt-2 flex flex-col gap-1 text-sm text-amber-900">
            @foreach ($lowStock->products as $product)
                <li wire:key="low-{{ $product->ulid }}">
                    @if ($linkProducts)
                        <a href="{{ route('shop.inventory.show', ['shop' => $shop, 'product' => $product]) }}" class="font-medium underline">{{ $product->name }}</a>
                    @else
                        <span class="font-medium">{{ $product->name }}</span>
                    @endif
                    – {{ trans_choice('inventory.low_stock.left', $product->stock_quantity, ['count' => $product->stock_quantity, 'threshold' => $product->low_stock_threshold]) }}
                </li>
            @endforeach
        </ul>
    </section>
@endif
