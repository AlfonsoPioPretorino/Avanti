@php
    $products = $this->products;
    $canManage = $this->canManage;
    $canViewCost = $this->canViewCost;
    $lowStock = $this->lowStock;
    $filtering = trim($search) !== '' || $stock !== '';
@endphp

<div class="mx-auto flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-ink">{{ __('inventory.index.title') }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ __('inventory.index.intro') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.button variant="secondary" :href="route('shop.sales.index', ['shop' => $shop])">{{ __('inventory.index.sales') }}</x-ui.button>
            <x-ui.button variant="secondary" :href="route('shop.sales.create', ['shop' => $shop])">{{ __('inventory.index.new_sale') }}</x-ui.button>
            @if ($canManage)
                <x-ui.button :href="route('shop.inventory.create', ['shop' => $shop])">{{ __('inventory.index.add') }}</x-ui.button>
            @endif
        </div>
    </div>

    @include('livewire.shop.inventory.partials.low-stock-alert', ['lowStock' => $lowStock, 'shop' => $shop, 'linkProducts' => $canManage])

    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="max-w-md flex-1">
            <x-ui.input type="search" wire:model.live.debounce.300ms="search" id="product-search"
                        :label="__('inventory.index.search')" :placeholder="__('inventory.index.search_placeholder')"
                        autocomplete="off" maxlength="100" />
        </div>
        <label class="flex min-h-11 items-center gap-3 text-sm text-ink">
            <input type="checkbox" id="filter-low-stock"
                   @checked($stock === \App\Livewire\Shop\Inventory\ProductIndex::FILTER_LOW)
                   x-on:change="$wire.set('stock', $event.target.checked ? @js(\App\Livewire\Shop\Inventory\ProductIndex::FILTER_LOW) : '')"
                   class="size-5 rounded border-stone-500 text-accent focus:ring-2 focus:ring-brand-700/30">
            {{ __('inventory.index.only_low') }}
        </label>
    </div>

    <x-ui.card :padding="false">
        @if ($products->isEmpty())
            @if (! $filtering)
                <x-ui.empty-state icon="list" :title="__('inventory.index.empty')">
                    {{ $canManage ? __('inventory.index.empty_hint') : __('inventory.index.empty_hint_staff') }}
                    @if ($canManage)
                        <x-slot:action>
                            <x-ui.button :href="route('shop.inventory.create', ['shop' => $shop])">{{ __('inventory.index.add') }}</x-ui.button>
                        </x-slot:action>
                    @endif
                </x-ui.empty-state>
            @else
                <x-ui.empty-state icon="search" :title="__('inventory.index.no_results')">
                    {{ __('inventory.index.no_results_hint') }}
                </x-ui.empty-state>
            @endif
        @else
            <div class="overflow-x-auto" role="region" tabindex="0" aria-label="{{ __('ui.scrollable_table', ['label' => __('inventory.index.caption')]) }}">
                <table class="min-w-full divide-y divide-stone-200 text-sm">
                    <caption class="sr-only">{{ __('inventory.index.caption') }}</caption>
                    <thead class="bg-stone-50 text-left text-xs font-semibold tracking-wide text-stone-600 uppercase">
                        <tr>
                            <th scope="col" class="px-5 py-3 sm:px-6">{{ __('inventory.index.columns.name') }}</th>
                            <th scope="col" class="px-3 py-3">{{ __('inventory.index.columns.code') }}</th>
                            <th scope="col" class="px-3 py-3 text-right">{{ __('inventory.index.columns.price') }}</th>
                            @if ($canViewCost)
                                <th scope="col" class="px-3 py-3 text-right">{{ __('inventory.index.columns.cost') }}</th>
                            @endif
                            <th scope="col" class="px-5 py-3 text-right sm:px-6">{{ __('inventory.index.columns.stock') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-200">
                        @foreach ($products as $product)
                            <tr wire:key="product-{{ $product->ulid }}" @class(['hover:bg-stone-50', 'text-stone-500' => ! $product->is_active])>
                                <td class="px-5 py-3 sm:px-6">
                                    @if ($canManage)
                                        <a href="{{ route('shop.inventory.show', ['shop' => $shop, 'product' => $product]) }}"
                                           class="font-medium text-brand-700 hover:underline">{{ $product->name }}</a>
                                    @else
                                        <span class="font-medium text-ink">{{ $product->name }}</span>
                                    @endif
                                    @if ($product->category)
                                        <span class="block text-stone-600">{{ $product->category }}</span>
                                    @endif
                                    @unless ($product->is_active)
                                        <x-ui.badge>{{ __('inventory.index.inactive') }}</x-ui.badge>
                                    @endunless
                                </td>
                                <td class="px-3 py-3 text-stone-700">
                                    @if ($product->sku)
                                        <span class="block whitespace-nowrap">{{ __('inventory.index.sku', ['code' => $product->sku]) }}</span>
                                    @endif
                                    @if ($product->barcode)
                                        <span class="block whitespace-nowrap text-stone-600">{{ $product->barcode }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-right whitespace-nowrap tabular-nums">{{ \App\Support\Money::format($product->price_cents) }}</td>
                                @if ($canViewCost)
                                    <td class="px-3 py-3 text-right whitespace-nowrap tabular-nums" data-test="cost">
                                        {{ $product->cost_cents === null ? '–' : \App\Support\Money::format($product->cost_cents) }}
                                    </td>
                                @endif
                                <td class="px-5 py-3 text-right whitespace-nowrap tabular-nums sm:px-6">
                                    @if ($product->isLowStock())
                                        <x-ui.badge variant="warning">{{ trans_choice('inventory.index.low_badge', $product->stock_quantity, ['count' => $product->stock_quantity]) }}</x-ui.badge>
                                    @else
                                        {{ $product->stock_quantity }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($products->total() > 0)
            <x-slot:footer class="flex flex-wrap items-center justify-between gap-3 text-sm text-stone-600">
                <span>{{ trans_choice('inventory.index.count', $products->total(), ['count' => $products->total()]) }}</span>
                @if ($products->hasPages())
                    <nav class="flex items-center gap-3" aria-label="{{ __('inventory.page', ['current' => $products->currentPage(), 'last' => $products->lastPage()]) }}">
                        <x-ui.button variant="secondary" size="sm" wire:click="previousPage" :disabled="$products->onFirstPage()">{!! __('pagination.previous') !!}</x-ui.button>
                        <span>{{ __('inventory.page', ['current' => $products->currentPage(), 'last' => $products->lastPage()]) }}</span>
                        <x-ui.button variant="secondary" size="sm" wire:click="nextPage" :disabled="! $products->hasMorePages()">{!! __('pagination.next') !!}</x-ui.button>
                    </nav>
                @endif
            </x-slot:footer>
        @endif
    </x-ui.card>
</div>
