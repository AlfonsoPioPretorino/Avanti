@php
    $product = $this->product;
    $movements = $this->movements;
    $timezone = $shop->timezone;
@endphp

<div class="mx-auto flex max-w-4xl flex-col gap-6">
    <div>
        <a href="{{ route('shop.inventory.index', ['shop' => $shop]) }}" class="text-sm font-medium text-brand-700 hover:underline">← {{ __('inventory.form.back') }}</a>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-bold text-ink">{{ $product->name }}</h1>
            @unless ($product->is_active)
                <x-ui.badge>{{ __('inventory.index.inactive') }}</x-ui.badge>
            @endunless
            @if ($product->isLowStock())
                <x-ui.badge variant="warning">{{ __('inventory.show.low') }}</x-ui.badge>
            @endif
            <x-ui.button class="ml-auto" variant="secondary" :href="route('shop.inventory.edit', ['shop' => $shop, 'product' => $product])">{{ __('inventory.show.edit') }}</x-ui.button>
        </div>
        @if ($product->category)
            <p class="mt-1 text-sm text-stone-600">{{ $product->category }}</p>
        @endif
    </div>

    <x-ui.card>
        <dl class="grid gap-4 text-sm sm:grid-cols-4">
            <div>
                <dt class="text-stone-600">{{ __('inventory.show.stock') }}</dt>
                <dd class="text-2xl font-bold text-ink tabular-nums" data-test="stock">{{ $product->stock_quantity }}</dd>
                @if ($product->low_stock_threshold !== null)
                    <dd class="text-stone-600">{{ __('inventory.show.threshold', ['count' => $product->low_stock_threshold]) }}</dd>
                @endif
            </div>
            <div>
                <dt class="text-stone-600">{{ __('inventory.fields.price') }}</dt>
                <dd class="font-semibold text-ink tabular-nums">{{ \App\Support\Money::format($product->price_cents) }}</dd>
                <dd class="text-stone-600">{{ __('inventory.show.vat', ['rate' => rtrim(rtrim(str_replace('.', ',', $product->vat_rate), '0'), ',')]) }}</dd>
            </div>
            <div>
                <dt class="text-stone-600">{{ __('inventory.fields.cost') }}</dt>
                <dd class="font-semibold text-ink tabular-nums">{{ $product->cost_cents === null ? '–' : \App\Support\Money::format($product->cost_cents) }}</dd>
            </div>
            <div>
                <dt class="text-stone-600">{{ __('inventory.show.codes') }}</dt>
                <dd class="text-ink">{{ $product->sku ? __('inventory.index.sku', ['code' => $product->sku]) : '–' }}</dd>
                @if ($product->barcode)
                    <dd class="text-stone-600">{{ $product->barcode }}</dd>
                @endif
            </div>
        </dl>
        <x-slot:footer class="flex flex-wrap gap-2">
            <x-ui.button x-on:click="$dispatch('open-modal', 'load-stock')">{{ __('inventory.show.load') }}</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="$dispatch('open-modal', 'adjust-stock')">{{ __('inventory.show.adjust') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.card>

    <section aria-labelledby="movements-title">
        <x-ui.card :padding="false">
            <x-slot:header>
                <h2 id="movements-title">{{ __('inventory.movements.title') }}</h2>
            </x-slot:header>

            @if ($movements->isEmpty())
                <x-ui.empty-state icon="list" :title="__('inventory.movements.empty')">
                    {{ __('inventory.movements.empty_hint') }}
                </x-ui.empty-state>
            @else
                <div class="overflow-x-auto" role="region" tabindex="0" aria-label="{{ __('ui.scrollable_table', ['label' => __('inventory.movements.title')]) }}">
                    <table class="min-w-full divide-y divide-stone-200 text-sm">
                        <caption class="sr-only">{{ __('inventory.movements.title') }}</caption>
                        <thead class="bg-stone-50 text-left text-xs font-semibold tracking-wide text-stone-600 uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-3 sm:px-6">{{ __('inventory.movements.columns.date') }}</th>
                                <th scope="col" class="px-3 py-3">{{ __('inventory.movements.columns.type') }}</th>
                                <th scope="col" class="px-3 py-3 text-right">{{ __('inventory.movements.columns.quantity') }}</th>
                                <th scope="col" class="px-3 py-3 text-right">{{ __('inventory.movements.columns.stock_after') }}</th>
                                <th scope="col" class="px-5 py-3 sm:px-6">{{ __('inventory.movements.columns.details') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-200">
                            @foreach ($movements as $movement)
                                <tr wire:key="movement-{{ $movement->id }}">
                                    <td class="px-5 py-3 whitespace-nowrap text-stone-700 sm:px-6">{{ \App\Support\DateFormat::dateTime($movement->created_at, $timezone) }}</td>
                                    <td class="px-3 py-3">{{ $movement->type->label() }}</td>
                                    <td @class(['px-3 py-3 text-right font-semibold tabular-nums', 'text-emerald-800' => $movement->quantity > 0, 'text-red-700' => $movement->quantity < 0])>
                                        {{ $movement->quantity > 0 ? '+'.$movement->quantity : $movement->quantity }}
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums">{{ $movement->stock_after }}</td>
                                    <td class="px-5 py-3 text-stone-700 sm:px-6">
                                        @if ($movement->unit_cost_cents !== null)
                                            <span class="block">{{ __('inventory.movements.unit_cost', ['cost' => \App\Support\Money::format($movement->unit_cost_cents)]) }}</span>
                                        @endif
                                        @if ($movement->saleItem?->sale)
                                            <a href="{{ route('shop.sales.show', ['shop' => $shop, 'sale' => $movement->saleItem->sale]) }}" class="block font-medium text-brand-700 hover:underline">{{ __('inventory.movements.see_sale') }}</a>
                                        @endif
                                        @if ($movement->note)
                                            <span class="block break-words">{{ $movement->note }}</span>
                                        @endif
                                        @if ($movement->createdBy)
                                            <span class="block text-stone-600">{{ __('inventory.movements.by', ['name' => trim($movement->createdBy->first_name.' '.$movement->createdBy->last_name)]) }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($movements->hasPages())
                <x-slot:footer class="flex flex-wrap items-center justify-end gap-3 text-sm text-stone-600">
                    <nav class="flex items-center gap-3" aria-label="{{ __('inventory.page', ['current' => $movements->currentPage(), 'last' => $movements->lastPage()]) }}">
                        <x-ui.button variant="secondary" size="sm" wire:click="previousPage('pagina')" :disabled="$movements->onFirstPage()">{!! __('pagination.previous') !!}</x-ui.button>
                        <span>{{ __('inventory.page', ['current' => $movements->currentPage(), 'last' => $movements->lastPage()]) }}</span>
                        <x-ui.button variant="secondary" size="sm" wire:click="nextPage('pagina')" :disabled="! $movements->hasMorePages()">{!! __('pagination.next') !!}</x-ui.button>
                    </nav>
                </x-slot:footer>
            @endif
        </x-ui.card>
    </section>

    <x-ui.modal name="load-stock" :title="__('inventory.load.title')" :show="$errors->hasAny(['load.quantity', 'load.unit_cost', 'load.note'])">
        <form wire:submit="loadStock" class="flex flex-col gap-4" novalidate>
            <p class="text-sm text-stone-600">{{ __('inventory.load.intro') }}</p>
            <x-ui.input wire:model="load_quantity" name="load.quantity" id="load-quantity" type="number" min="1" max="99999" step="1" :label="__('inventory.fields.quantity')" required />
            <x-ui.input wire:model="load_unit_cost" name="load.unit_cost" id="load-unit-cost" inputmode="decimal" :label="__('inventory.fields.unit_cost')"
                        :hint="$product->cost_cents === null ? __('inventory.load.cost_hint_empty') : __('inventory.load.cost_hint', ['cost' => \App\Support\Money::format($product->cost_cents)])" />
            <x-ui.input wire:model="load_note" name="load.note" id="load-note" :label="__('inventory.fields.note')" :placeholder="__('inventory.load.note_placeholder')" maxlength="255" />
            <div class="flex justify-end gap-3">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'load-stock')">{{ __('inventory.actions.cancel') }}</x-ui.button>
                <x-ui.button type="submit">{{ __('inventory.load.submit') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal name="adjust-stock" :title="__('inventory.adjust.title')" :show="$errors->hasAny(['adjust.counted', 'adjust.note'])">
        <form wire:submit="adjustStock" class="flex flex-col gap-4" novalidate>
            <p class="text-sm text-stone-600">{{ __('inventory.adjust.intro', ['count' => $product->stock_quantity]) }}</p>
            <x-ui.input wire:model="counted" name="adjust.counted" id="adjust-counted" type="number" min="0" max="99999" step="1" :label="__('inventory.fields.counted')" required />
            <x-ui.input wire:model="adjust_note" name="adjust.note" id="adjust-note" :label="__('inventory.fields.reason')" :placeholder="__('inventory.adjust.note_placeholder')" maxlength="255" required />
            <div class="flex justify-end gap-3">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'adjust-stock')">{{ __('inventory.actions.cancel') }}</x-ui.button>
                <x-ui.button type="submit">{{ __('inventory.adjust.submit') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
