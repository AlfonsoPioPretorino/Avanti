@php
    $products = $this->products;
    $customer = $this->selectedCustomer;
    $timezone = $shop->timezone;
@endphp

<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div>
        <a href="{{ route('shop.sales.index', ['shop' => $shop]) }}" class="text-sm font-medium text-brand-700 hover:underline">← {{ __('inventory.sale.back') }}</a>
        <h1 class="mt-2 text-2xl font-bold text-ink">{{ __('inventory.new_sale.title') }}</h1>
        <p class="mt-1 text-sm text-stone-600">{{ __('inventory.new_sale.intro') }}</p>
    </div>

    @if ($products->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="list" :title="__('inventory.new_sale.no_products')" compact>
                {{ __('inventory.new_sale.no_products_hint') }}
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <form wire:submit="save" class="flex flex-col gap-6" novalidate>
            <x-ui.card>
                <x-slot:header>{{ __('inventory.new_sale.products') }}</x-slot:header>

                <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-end">
                    <div class="flex-1">
                        <x-ui.input wire:model="code" wire:keydown.enter.prevent="addByCode" id="sale-code" name="code"
                                    :label="__('inventory.new_sale.code')" :hint="__('inventory.new_sale.code_hint')" maxlength="64" autocomplete="off" />
                    </div>
                    <x-ui.button variant="secondary" wire:click="addByCode">{{ __('inventory.new_sale.add_code') }}</x-ui.button>
                </div>

                @error('lines') <p class="mb-3 text-sm font-medium text-red-700">{{ $message }}</p> @enderror

                <ul class="flex flex-col gap-4">
                    @foreach ($lines as $i => $line)
                        @php($selected = $products->get((string) $line['product']))
                        <li wire:key="line-{{ $i }}" class="grid gap-3 sm:grid-cols-[1fr_7rem_auto] sm:items-end">
                            <div class="flex flex-col gap-1.5">
                                <label for="line-{{ $i }}-product" class="text-sm font-medium text-ink">{{ __('inventory.fields.product') }}</label>
                                <select id="line-{{ $i }}-product" wire:model.live="lines.{{ $i }}.product"
                                        @error("lines.$i.product") aria-invalid="true" aria-describedby="line-{{ $i }}-product-error" @enderror
                                        class="block w-full rounded-xl border border-stone-500 bg-white px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm">
                                    <option value="">{{ __('inventory.new_sale.choose_product') }}</option>
                                    @foreach ($products as $product)
                                        <option value="{{ $product->ulid }}" @disabled($product->stock_quantity === 0 && $line['product'] !== $product->ulid)>
                                            {{ __('inventory.new_sale.product_option', ['name' => $product->name, 'price' => \App\Support\Money::format($product->price_cents), 'stock' => $product->stock_quantity]) }}
                                        </option>
                                    @endforeach
                                </select>
                                @error("lines.$i.product") <p id="line-{{ $i }}-product-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                            </div>
                            <x-ui.input wire:model.live.debounce.300ms="lines.{{ $i }}.quantity" name="lines.{{ $i }}.quantity" id="line-{{ $i }}-quantity"
                                        type="number" min="1" :max="\App\Actions\Inventory\RecordSale::MAX_LINE_QUANTITY" step="1" :label="__('inventory.fields.quantity')" />
                            <x-ui.button variant="ghost" size="sm" wire:click="removeLine({{ $i }})"
                                         :aria-label="__('inventory.new_sale.remove_line_named', ['n' => $i + 1])">{{ __('inventory.new_sale.remove_line') }}</x-ui.button>
                        </li>
                    @endforeach
                </ul>

                @if (count($lines) < \App\Actions\Inventory\RecordSale::MAX_LINES)
                    <x-ui.button class="mt-4" variant="secondary" size="sm" wire:click="addLine">{{ __('inventory.new_sale.add_line') }}</x-ui.button>
                @endif

                <x-slot:footer class="flex justify-end">
                    <span class="text-base font-bold text-ink" data-test="sale-total" aria-live="polite">{{ __('inventory.sale.total', ['total' => \App\Support\Money::format($this->total)]) }}</span>
                </x-slot:footer>
            </x-ui.card>

            <x-ui.card>
                <x-slot:header>{{ __('inventory.new_sale.customer_section') }}</x-slot:header>
                @if ($customer)
                    <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <span class="font-medium text-ink">{{ $customer->full_name }}</span>
                        <x-ui.button variant="ghost" size="sm" wire:click="clearCustomer">{{ __('inventory.new_sale.change_customer') }}</x-ui.button>
                    </div>
                    @if ($this->appointmentOptions->isNotEmpty())
                        <div class="mt-4">
                            <x-ui.select wire:model="appointment" name="appointment" :label="__('inventory.fields.appointment')" :selected="$appointment"
                                         :placeholder="__('inventory.new_sale.no_appointment')"
                                         :options="$this->appointmentOptions->mapWithKeys(fn ($a) => [$a->ulid => __('inventory.sale.appointment', ['service' => $a->service_name, 'when' => \App\Support\DateFormat::dateTime($a->starts_at, $timezone)])])->all()" />
                        </div>
                    @endif
                @else
                    <x-ui.input type="search" wire:model.live.debounce.300ms="customerSearch" id="sale-customer-search" name="customer"
                                :label="__('inventory.new_sale.customer_search')" :hint="__('inventory.new_sale.customer_hint')" autocomplete="off" maxlength="100" />
                    @if ($this->customerResults->isNotEmpty())
                        <ul class="mt-2 divide-y divide-stone-200 rounded-xl ring-1 ring-stone-200">
                            @foreach ($this->customerResults as $result)
                                <li wire:key="customer-{{ $result->ulid }}">
                                    <button type="button" wire:click="selectCustomer('{{ $result->ulid }}')"
                                            class="flex min-h-11 w-full items-center px-4 py-2 text-left text-sm text-ink hover:bg-stone-50 focus-visible:outline-2 focus-visible:outline-brand-700">
                                        {{ $result->full_name }}
                                        @if ($result->phone) <span class="ml-2 text-stone-600">{{ \App\Support\Phone::formatInternational($result->phone) ?? $result->phone }}</span> @endif
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($customerSearch)) >= 2)
                        <p class="mt-2 text-sm text-stone-600">{{ __('inventory.new_sale.no_customer_found') }}</p>
                    @endif
                @endif
                @error('appointment') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
            </x-ui.card>

            <x-ui.card>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.select wire:model="payment_method" :label="__('inventory.fields.payment_method')" :options="$this->paymentOptions" :selected="$payment_method" :placeholder="__('inventory.new_sale.no_payment_method')" />
                    <x-ui.input wire:model="note" :label="__('inventory.fields.note')" maxlength="255" />
                </div>
            </x-ui.card>

            <div class="flex justify-end">
                <x-ui.button type="submit">{{ __('inventory.new_sale.submit') }}</x-ui.button>
            </div>
        </form>
    @endif
</div>
