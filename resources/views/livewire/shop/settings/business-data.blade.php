<div class="mx-auto max-w-3xl">
    @include('livewire.shop.settings.partials.tabs', ['current' => 'shop.settings.business'])

    <form wire:submit="save" novalidate>
        <x-ui.card>
            <x-slot:header>{{ __('settings.business.title') }}</x-slot:header>

            <p class="mb-5 text-sm text-stone-600">{{ __('settings.business.intro') }}</p>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-ui.input wire:model="legal_name" :label="__('settings.business.legal_name')" autocomplete="organization" />
                </div>
                <x-ui.input wire:model="vat_number" :label="__('settings.business.vat_number')" :hint="__('settings.business.vat_number_hint')"
                            inputmode="numeric" maxlength="20" />
                <x-ui.input wire:model="tax_code" :label="__('settings.business.tax_code')" :hint="__('settings.business.tax_code_hint')"
                            maxlength="20" class="uppercase" />
                <x-ui.input wire:model="pec" type="email" :label="__('settings.business.pec')" />
                <x-ui.input wire:model="sdi_code" :label="__('settings.business.sdi_code')" :hint="__('settings.business.sdi_code_hint')"
                            maxlength="7" class="uppercase" />
            </div>

            <x-slot:footer class="flex justify-end">
                <x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.card>
    </form>
</div>
