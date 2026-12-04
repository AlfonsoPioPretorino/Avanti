<div class="mx-auto max-w-3xl">
    @include('livewire.shop.settings.partials.tabs', ['current' => 'shop.settings.profile'])

    <form wire:submit="save" novalidate>
        <x-ui.card>
            <x-slot:header>{{ __('settings.profile.title') }}</x-slot:header>

            <p class="mb-5 text-sm text-stone-600">{{ __('settings.profile.intro') }}</p>

            <div class="grid gap-5">
                <x-ui.input wire:model="name" :label="__('settings.profile.name')" required maxlength="120" />

                <x-ui.select wire:model="category_id" :label="__('settings.profile.category')" :options="$categories"
                             :selected="$category_id" placeholder required />

                <div class="flex flex-col gap-1.5">
                    <label for="field-description" class="text-sm font-medium text-ink">{{ __('settings.profile.description') }}</label>
                    <textarea id="field-description" wire:model="description" rows="5" maxlength="2000"
                              aria-describedby="field-description-hint"
                              @error('description') aria-invalid="true" @enderror
                              @class([
                                  'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-base text-ink shadow-sm sm:text-sm',
                                  'focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none',
                                  'border-red-600' => $errors->has('description'),
                                  'border-stone-500' => ! $errors->has('description'),
                              ])></textarea>
                    <p id="field-description-hint" class="text-sm text-stone-600">{{ __('settings.profile.description_hint') }}</p>
                    @error('description') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-medium text-ink">{{ __('settings.profile.public_url') }}</span>
                    <p class="rounded-xl bg-stone-100 px-3.5 py-2.5 font-mono text-sm break-all text-stone-700">{{ $publicUrl }}</p>
                    <p class="text-sm text-stone-600">{{ __('settings.profile.public_url_hint') }}</p>
                </div>
            </div>

            <h2 class="mt-8 mb-4 text-base font-semibold text-ink">{{ __('settings.profile.address_section') }}</h2>
            <div class="grid gap-5 sm:grid-cols-6">
                <div class="sm:col-span-6">
                    <x-ui.input wire:model="address_line" :label="__('settings.profile.address_line')" autocomplete="street-address" />
                </div>
                <div class="sm:col-span-2">
                    <x-ui.input wire:model="postal_code" :label="__('settings.profile.postal_code')" inputmode="numeric" maxlength="5" autocomplete="postal-code" />
                </div>
                <div class="sm:col-span-3">
                    <x-ui.input wire:model="city" :label="__('settings.profile.city')" autocomplete="address-level2" />
                </div>
                <div class="sm:col-span-1">
                    <x-ui.input wire:model="province" :label="__('settings.profile.province')" maxlength="2" class="uppercase" />
                </div>
            </div>

            <h2 class="mt-8 mb-4 text-base font-semibold text-ink">{{ __('settings.profile.contacts_section') }}</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.input wire:model="phone" type="tel" :label="__('settings.profile.phone')" autocomplete="tel" />
                <x-ui.input wire:model="email" type="email" :label="__('settings.profile.email')" autocomplete="email" />
                <div class="sm:col-span-2">
                    <x-ui.input wire:model="website" type="text" inputmode="url" :label="__('settings.profile.website')"
                                :hint="__('settings.profile.website_hint')" />
                </div>
            </div>

            <x-slot:footer class="flex justify-end">
                <x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.card>
    </form>
</div>
