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

    {{-- Map pin (App\Domain\Geo\ShopLocation): geocoded from the address, adjustable by hand. --}}
    <section class="mt-6" aria-labelledby="location-title" data-location-settings>
        <x-ui.card>
            <x-slot:header><span id="location-title">{{ __('maps.settings.title') }}</span></x-slot:header>

            <p class="mb-3 text-sm text-stone-600">{{ __('maps.settings.intro') }}</p>

            <p class="mb-4 rounded-xl bg-stone-100 px-3.5 py-2.5 text-sm text-stone-700" data-location-status>
                @if ($location['source'] === \App\Enums\LocationSource::Manual)
                    {{ __('maps.settings.status_manual') }}
                @elseif ($location['coordinates'] !== null)
                    {{ __('maps.settings.status_geocoded') }}
                @elseif ($location['hasAddress'])
                    {{ __('maps.settings.status_pending') }}
                @else
                    {{ __('maps.settings.status_no_address') }}
                @endif
            </p>

            <div wire:key="location-map-{{ md5((string) json_encode([$location['map']['lat'], $location['map']['lng']])) }}"
                 x-data="locationPicker(@js($location['map']))">
                <div wire:ignore>
                    <div x-ref="map" class="relative z-0 h-72 w-full overflow-hidden rounded-xl ring-1 ring-stone-200 sm:h-80"
                         role="application" aria-label="{{ __('maps.settings.map_label') }}"></div>
                </div>
                <p x-show="dirty" x-cloak class="mt-2 text-sm font-medium text-amber-800" role="status">{{ __('maps.settings.unsaved') }}</p>

                <div class="mt-4 flex flex-wrap justify-end gap-3">
                    @if ($location['hasAddress'] && ($location['source'] === \App\Enums\LocationSource::Manual || $location['coordinates'] === null))
                        <x-ui.button variant="secondary" type="button" wire:click="useAddressLocation" data-use-address>{{ __('maps.settings.use_address') }}</x-ui.button>
                    @endif
                    <x-ui.button type="button" x-on:click="save()" x-bind:disabled="! dirty">{{ __('maps.settings.save') }}</x-ui.button>
                </div>
            </div>
        </x-ui.card>
    </section>
</div>
