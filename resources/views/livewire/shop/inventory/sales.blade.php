@php
    $sales = $this->sales;
    $timezone = $shop->timezone;
@endphp

<div class="mx-auto flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('shop.inventory.index', ['shop' => $shop]) }}" class="text-sm font-medium text-brand-700 hover:underline">← {{ __('inventory.form.back') }}</a>
            <h1 class="mt-2 text-2xl font-bold text-ink">{{ __('inventory.sales.title') }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ __('inventory.sales.intro') }}</p>
        </div>
        <x-ui.button :href="route('shop.sales.create', ['shop' => $shop])">{{ __('inventory.index.new_sale') }}</x-ui.button>
    </div>

    <x-ui.card :padding="false">
        @if ($sales->isEmpty())
            <x-ui.empty-state icon="list" :title="__('inventory.sales.empty')">
                {{ __('inventory.sales.empty_hint') }}
                <x-slot:action>
                    <x-ui.button variant="secondary" :href="route('shop.sales.create', ['shop' => $shop])">{{ __('inventory.index.new_sale') }}</x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>
        @else
            <div class="overflow-x-auto" role="region" tabindex="0" aria-label="{{ __('ui.scrollable_table', ['label' => __('inventory.sales.caption')]) }}">
                <table class="min-w-full divide-y divide-stone-200 text-sm">
                    <caption class="sr-only">{{ __('inventory.sales.caption') }}</caption>
                    <thead class="bg-stone-50 text-left text-xs font-semibold tracking-wide text-stone-600 uppercase">
                        <tr>
                            <th scope="col" class="px-5 py-3 sm:px-6">{{ __('inventory.sales.columns.date') }}</th>
                            <th scope="col" class="px-3 py-3">{{ __('inventory.sales.columns.customer') }}</th>
                            <th scope="col" class="px-3 py-3">{{ __('inventory.sales.columns.seller') }}</th>
                            <th scope="col" class="px-3 py-3 text-right">{{ __('inventory.sales.columns.items') }}</th>
                            <th scope="col" class="px-5 py-3 text-right sm:px-6">{{ __('inventory.sales.columns.total') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-200">
                        @foreach ($sales as $sale)
                            <tr wire:key="sale-{{ $sale->ulid }}" class="hover:bg-stone-50">
                                <td class="px-5 py-3 whitespace-nowrap sm:px-6">
                                    <a href="{{ route('shop.sales.show', ['shop' => $shop, 'sale' => $sale]) }}" class="font-medium text-brand-700 hover:underline">
                                        {{ \App\Support\DateFormat::dateTime($sale->sold_at, $timezone) }}
                                    </a>
                                </td>
                                <td class="px-3 py-3 text-stone-700">
                                    {{ $sale->customer ? ($sale->customer->trashed() ? __('shop.dashboard.deleted_customer') : $sale->customer->full_name) : __('inventory.sales.no_customer') }}
                                </td>
                                <td class="px-3 py-3 text-stone-700">{{ $sale->seller?->display_name ?? '–' }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">
                                    {{ (int) $sale->items_quantity }}
                                    @if ((int) $sale->returned_quantity > 0)
                                        <x-ui.badge>{{ trans_choice('inventory.sales.returned_badge', (int) $sale->returned_quantity, ['count' => (int) $sale->returned_quantity]) }}</x-ui.badge>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-right whitespace-nowrap tabular-nums sm:px-6">
                                    {{ \App\Support\Money::format($sale->total_cents) }}
                                    @if ($sale->payment_method)
                                        <span class="block text-xs text-stone-600">{{ $sale->payment_method->label() }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($sales->hasPages())
            <x-slot:footer class="flex flex-wrap items-center justify-end gap-3 text-sm text-stone-600">
                <nav class="flex items-center gap-3" aria-label="{{ __('inventory.page', ['current' => $sales->currentPage(), 'last' => $sales->lastPage()]) }}">
                    <x-ui.button variant="secondary" size="sm" wire:click="previousPage('pagina')" :disabled="$sales->onFirstPage()">{!! __('pagination.previous') !!}</x-ui.button>
                    <span>{{ __('inventory.page', ['current' => $sales->currentPage(), 'last' => $sales->lastPage()]) }}</span>
                    <x-ui.button variant="secondary" size="sm" wire:click="nextPage('pagina')" :disabled="! $sales->hasMorePages()">{!! __('pagination.next') !!}</x-ui.button>
                </nav>
            </x-slot:footer>
        @endif
    </x-ui.card>
</div>
