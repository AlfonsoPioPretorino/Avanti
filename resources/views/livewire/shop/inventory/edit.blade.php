<div class="mx-auto flex max-w-2xl flex-col gap-6">
    <div>
        <a href="{{ $productUlid ? route('shop.inventory.show', ['shop' => $shop, 'product' => $productUlid]) : route('shop.inventory.index', ['shop' => $shop]) }}"
           class="text-sm font-medium text-brand-700 hover:underline">← {{ $productUlid ? __('inventory.form.back_product') : __('inventory.form.back') }}</a>
        <h1 class="mt-2 text-2xl font-bold text-ink">{{ $title }}</h1>
    </div>

    <form wire:submit="save" class="flex flex-col gap-6" novalidate>
        <x-ui.card>
            <div class="flex flex-col gap-4">
                <x-ui.input wire:model="name" :label="__('inventory.fields.name')" :placeholder="__('inventory.form.name_placeholder')" maxlength="120" required />
                <x-ui.input wire:model="category" :label="__('inventory.fields.category')" :hint="__('inventory.form.category_hint')" maxlength="80" list="product-categories" autocomplete="off" />
                <datalist id="product-categories">
                    @foreach ($this->categorySuggestions as $suggestion)
                        <option value="{{ $suggestion }}"></option>
                    @endforeach
                </datalist>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input wire:model="sku" :label="__('inventory.fields.sku')" :hint="__('inventory.form.sku_hint')" maxlength="64" autocomplete="off" />
                    <x-ui.input wire:model="barcode" :label="__('inventory.fields.barcode')" :hint="__('inventory.form.barcode_hint')" maxlength="64" inputmode="numeric" autocomplete="off" />
                </div>
            </div>
        </x-ui.card>

        <x-ui.card>
            <x-slot:header>{{ __('inventory.form.price_section') }}</x-slot:header>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input wire:model="price" inputmode="decimal" :label="__('inventory.fields.price')" :placeholder="__('inventory.form.price_placeholder')" :hint="__('inventory.form.price_hint')" required />
                <x-ui.select wire:model="vat_rate" :label="__('inventory.fields.vat_rate')" :options="$this->vatOptions" :selected="$vat_rate" required />
                <x-ui.input wire:model="cost" inputmode="decimal" :label="__('inventory.fields.cost')" :placeholder="__('inventory.form.price_placeholder')" :hint="__('inventory.form.cost_hint')" />
            </div>
        </x-ui.card>

        <x-ui.card>
            <x-slot:header>{{ __('inventory.form.stock_section') }}</x-slot:header>
            <div class="grid gap-4 sm:grid-cols-2">
                @if ($productUlid === null)
                    <x-ui.input wire:model="initial_stock" type="number" min="0" max="99999" step="1" :label="__('inventory.fields.initial_stock')" :hint="__('inventory.form.initial_stock_hint')" />
                @endif
                <x-ui.input wire:model="low_stock_threshold" type="number" min="0" max="99999" step="1" :label="__('inventory.fields.low_stock_threshold')" :hint="__('inventory.form.threshold_hint')" />
            </div>
            @if ($productUlid !== null)
                <p class="mt-3 text-sm text-stone-600">{{ __('inventory.form.stock_hint') }}</p>
            @endif
        </x-ui.card>

        <x-ui.card>
            <label class="flex items-start gap-3 text-sm text-ink">
                <input type="checkbox" wire:model="is_active" class="mt-0.5 size-5 rounded border-stone-500 text-accent focus:ring-2 focus:ring-brand-700/30">
                <span>
                    <span class="font-medium">{{ __('inventory.fields.is_active') }}</span>
                    <span class="block text-stone-600">{{ __('inventory.form.active_help') }}</span>
                </span>
            </label>
        </x-ui.card>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
            @if ($productUlid !== null)
                <x-ui.button wire:click="delete" wire:confirm="{{ __('inventory.form.delete_confirm', ['name' => $name]) }}" variant="ghost">
                    {{ __('inventory.form.delete') }}
                </x-ui.button>
            @else
                <span></span>
            @endif
            <x-ui.button type="submit">{{ __('inventory.form.save') }}</x-ui.button>
        </div>
    </form>
</div>
