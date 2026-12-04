@php
    $sale = $this->sale;
    $canReturn = $this->canReturn;
    $timezone = $shop->timezone;
    $returnedCents = $sale->items->sum(fn ($item) => $item->returned_quantity * $item->unit_price_cents);
@endphp

<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div>
        <a href="{{ route('shop.sales.index', ['shop' => $shop]) }}" class="text-sm font-medium text-brand-700 hover:underline">← {{ __('inventory.sale.back') }}</a>
        <h1 class="mt-2 text-2xl font-bold text-ink">{{ __('inventory.sale.heading', ['date' => \App\Support\DateFormat::dateTime($sale->sold_at, $timezone)]) }}</h1>
    </div>

    <x-ui.card>
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-stone-600">{{ __('inventory.fields.customer') }}</dt>
                <dd class="text-ink">
                    @if ($sale->customer && ! $sale->customer->trashed())
                        <a href="{{ route('shop.customers.show', ['shop' => $shop, 'customer' => $sale->customer]) }}" class="font-medium text-brand-700 hover:underline">{{ $sale->customer->full_name }}</a>
                    @elseif ($sale->customer)
                        {{ __('shop.dashboard.deleted_customer') }}
                    @else
                        {{ __('inventory.sales.no_customer') }}
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-stone-600">{{ __('inventory.fields.appointment') }}</dt>
                <dd class="text-ink">
                    {{ $sale->appointment
                        ? __('inventory.sale.appointment', ['service' => $sale->appointment->service_name, 'when' => \App\Support\DateFormat::dateTime($sale->appointment->starts_at, $timezone)])
                        : '–' }}
                </dd>
            </div>
            <div>
                <dt class="text-stone-600">{{ __('inventory.sales.columns.seller') }}</dt>
                <dd class="text-ink">{{ $sale->seller?->display_name ?? '–' }}</dd>
            </div>
            <div>
                <dt class="text-stone-600">{{ __('inventory.fields.payment_method') }}</dt>
                <dd class="text-ink">{{ $sale->payment_method?->label() ?? '–' }}</dd>
            </div>
            @if ($sale->note)
                <div class="sm:col-span-2">
                    <dt class="text-stone-600">{{ __('inventory.fields.note') }}</dt>
                    <dd class="break-words text-ink">{{ $sale->note }}</dd>
                </div>
            @endif
        </dl>
    </x-ui.card>

    <section aria-labelledby="sale-lines-title">
        <x-ui.card :padding="false">
            <x-slot:header>
                <h2 id="sale-lines-title">{{ __('inventory.sale.lines') }}</h2>
            </x-slot:header>
            <ul class="divide-y divide-stone-200">
                @foreach ($sale->items as $item)
                    <li wire:key="item-{{ $item->id }}" class="flex flex-col gap-3 px-5 py-4 sm:px-6">
                        <div class="flex flex-wrap items-start justify-between gap-3 text-sm">
                            <div>
                                <p class="font-medium text-ink">{{ $item->product_name }}</p>
                                <p class="text-stone-600">
                                    {{ __('inventory.sale.line', ['quantity' => $item->quantity, 'price' => \App\Support\Money::format($item->unit_price_cents)]) }}
                                    @if ($item->sku) · {{ __('inventory.index.sku', ['code' => $item->sku]) }} @endif
                                </p>
                                @if ($item->returned_quantity > 0)
                                    <x-ui.badge>{{ trans_choice('inventory.sales.returned_badge', $item->returned_quantity, ['count' => $item->returned_quantity]) }}</x-ui.badge>
                                @endif
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-semibold whitespace-nowrap text-ink tabular-nums">{{ \App\Support\Money::format($item->line_total_cents) }}</span>
                                @if ($canReturn && $item->returnableQuantity() > 0 && $returningItemId !== $item->id)
                                    <x-ui.button variant="ghost" size="sm" wire:click="startReturn({{ $item->id }})">{{ __('inventory.sale.return') }}</x-ui.button>
                                @endif
                            </div>
                        </div>

                        @if ($returningItemId === $item->id)
                            <form wire:submit="confirmReturn" class="flex flex-col gap-3 rounded-xl bg-stone-50 p-4" novalidate>
                                <p class="text-sm text-stone-700">{{ trans_choice('inventory.sale.return_intro', $item->returnableQuantity(), ['count' => $item->returnableQuantity()]) }}</p>
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <x-ui.input wire:model="return_quantity" name="quantity" id="return-quantity" type="number" min="1" :max="$item->returnableQuantity()" step="1" :label="__('inventory.fields.quantity')" required />
                                    <div class="sm:col-span-2">
                                        <x-ui.input wire:model="return_note" name="note" id="return-note" :label="__('inventory.fields.note')" :placeholder="__('inventory.sale.return_note_placeholder')" maxlength="255" />
                                    </div>
                                </div>
                                <div class="flex justify-end gap-2">
                                    <x-ui.button variant="secondary" size="sm" wire:click="cancelReturn">{{ __('inventory.actions.cancel') }}</x-ui.button>
                                    <x-ui.button type="submit" size="sm">{{ __('inventory.sale.return_submit') }}</x-ui.button>
                                </div>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            <x-slot:footer class="flex flex-col items-end gap-1 text-sm">
                <span class="text-base font-bold text-ink">{{ __('inventory.sale.total', ['total' => \App\Support\Money::format($sale->total_cents)]) }}</span>
                @if ($returnedCents > 0)
                    <span class="text-stone-600">{{ __('inventory.sale.returned_total', ['total' => \App\Support\Money::format($returnedCents)]) }}</span>
                @endif
            </x-slot:footer>
        </x-ui.card>
    </section>
</div>
