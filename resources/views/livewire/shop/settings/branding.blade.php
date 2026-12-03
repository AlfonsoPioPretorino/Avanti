@php
    $fileButton = 'inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-white px-3 py-1.5 text-sm font-semibold text-ink ring-1 ring-stone-300 ring-inset hover:bg-stone-50 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand-700';
@endphp

<div class="mx-auto max-w-3xl">
    @include('livewire.shop.settings.partials.tabs', ['current' => 'shop.settings.branding'])

    <div class="flex flex-col gap-6">
        {{-- Logo & cover --}}
        <x-ui.card>
            <x-slot:header>{{ __('settings.branding.title') }}</x-slot:header>

            <p class="mb-5 text-sm text-stone-600">{{ __('settings.branding.intro') }} {{ __('settings.branding.upload_hint') }}</p>

            <div class="grid gap-8">
                <section aria-labelledby="logo-heading" class="flex flex-wrap items-center gap-5">
                    <div class="flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-stone-100 ring-1 ring-stone-200">
                        @if ($logoUrl)
                            <img src="{{ $logoUrl }}" alt="" class="size-full object-contain">
                        @else
                            <span class="px-2 text-center text-xs text-stone-600">{{ __('settings.branding.no_logo') }}</span>
                        @endif
                    </div>
                    <div class="flex flex-col gap-2">
                        <h2 id="logo-heading" class="text-sm font-semibold text-ink">{{ __('settings.branding.logo') }}</h2>
                        <p class="text-sm text-stone-600">{{ __('settings.branding.logo_hint') }}</p>
                        <div class="flex flex-wrap gap-2">
                            <label class="{{ $fileButton }}">
                                {{ $logoUrl ? __('settings.branding.replace') : __('settings.branding.choose_file') }}
                                <input type="file" wire:model="logo" accept="image/jpeg,image/png,image/webp" class="sr-only">
                            </label>
                            @if ($logoUrl)
                                <x-ui.button variant="ghost" size="sm" wire:click="removeLogo">{{ __('settings.branding.remove') }}</x-ui.button>
                            @endif
                        </div>
                        <p wire:loading wire:target="logo" class="text-sm text-stone-600">{{ __('settings.branding.uploading') }}</p>
                        @error('logo') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                    </div>
                </section>

                <section aria-labelledby="cover-heading" class="flex flex-col gap-3">
                    <h2 id="cover-heading" class="text-sm font-semibold text-ink">{{ __('settings.branding.cover') }}</h2>
                    <div class="flex aspect-[8/3] w-full items-center justify-center overflow-hidden rounded-2xl bg-stone-100 ring-1 ring-stone-200">
                        @if ($coverUrl)
                            <img src="{{ $coverUrl }}" alt="" class="size-full object-cover">
                        @else
                            <span class="text-sm text-stone-600">{{ __('settings.branding.no_cover') }}</span>
                        @endif
                    </div>
                    <p class="text-sm text-stone-600">{{ __('settings.branding.cover_hint') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <label class="{{ $fileButton }}">
                            {{ $coverUrl ? __('settings.branding.replace') : __('settings.branding.choose_file') }}
                            <input type="file" wire:model="cover" accept="image/jpeg,image/png,image/webp" class="sr-only">
                        </label>
                        @if ($coverUrl)
                            <x-ui.button variant="ghost" size="sm" wire:click="removeCover">{{ __('settings.branding.remove') }}</x-ui.button>
                        @endif
                    </div>
                    <p wire:loading wire:target="cover" class="text-sm text-stone-600">{{ __('settings.branding.uploading') }}</p>
                    @error('cover') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                </section>
            </div>
        </x-ui.card>

        {{-- Accent colour --}}
        <x-ui.card>
            <x-slot:header>{{ __('settings.branding.accent') }}</x-slot:header>

            <form wire:submit="saveAccent" class="flex flex-col gap-5" novalidate>
                <p class="text-sm text-stone-600">{{ __('settings.branding.accent_hint') }}</p>

                <div class="flex flex-wrap items-end gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="accent-picker" class="text-sm font-medium text-ink">{{ __('settings.branding.accent_picker') }}</label>
                        <input id="accent-picker" type="color" value="{{ $accentPicker }}" wire:model.live.debounce.200ms="accentColor"
                               class="h-11 w-16 cursor-pointer rounded-xl border border-stone-500 bg-white p-1">
                    </div>
                    <div class="w-40">
                        <x-ui.input wire:model.live.debounce.400ms="accentColor" :label="__('settings.branding.accent_hex')"
                                    placeholder="#C2372E" maxlength="7" class="font-mono uppercase" />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <span class="text-sm font-medium text-ink">{{ __('settings.branding.accent_preview') }}</span>
                        <span class="inline-flex items-center justify-center rounded-xl px-4 py-2.5 text-sm font-semibold text-white shadow-sm"
                              style="background-color: {{ $accentPreview }}">
                            {{ __('settings.branding.accent_preview_button') }}
                        </span>
                    </div>
                </div>

                <div aria-live="polite">
                    @if ($accentFallback)
                        <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-600/30">
                            {{ __('settings.branding.accent_fallback', ['ratio' => number_format((float) $accentRatio, 2, ',', '.')]) }}
                        </p>
                    @elseif (trim($accentColor) === '')
                        <p class="text-sm text-stone-600">{{ __('settings.branding.accent_default') }}</p>
                    @endif
                </div>

                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" size="sm">{{ __('settings.branding.accent_save') }}</x-ui.button>
                    <x-ui.button variant="ghost" size="sm" wire:click="resetAccent">{{ __('settings.branding.accent_reset') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Gallery --}}
        <x-ui.card>
            <x-slot:header class="flex items-center justify-between gap-3">
                <span>{{ __('settings.branding.gallery') }}</span>
                <x-ui.badge>{{ __('settings.branding.gallery_count', ['count' => $photoList->count(), 'max' => $maxPhotos]) }}</x-ui.badge>
            </x-slot:header>

            <p class="mb-4 text-sm text-stone-600">
                {{ __('settings.branding.gallery_hint', ['max' => $maxPhotos]) }} {{ __('settings.branding.upload_hint') }}
            </p>

            @if ($remaining > 0)
                <label class="{{ $fileButton }}">
                    {{ __('settings.branding.gallery_add') }}
                    <input type="file" wire:model="photos" multiple accept="image/jpeg,image/png,image/webp" class="sr-only">
                </label>
                <p wire:loading wire:target="photos" class="mt-2 text-sm text-stone-600">{{ __('settings.branding.uploading') }}</p>
            @else
                <p class="text-sm text-stone-600">{{ __('settings.branding.gallery_full') }}</p>
            @endif
            @error('photos') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
            @foreach ($errors->get('photos.*') as $messages)
                <p class="mt-2 text-sm font-medium text-red-700">{{ $messages[0] }}</p>
            @endforeach

            @if ($photoList->isEmpty())
                <x-ui.empty-state icon="photo" :title="__('settings.branding.gallery_empty')" class="mt-5 rounded-2xl bg-stone-50 ring-1 ring-stone-200">
                    {{ __('settings.branding.gallery_empty_hint') }}
                </x-ui.empty-state>
            @else
                <ul class="mt-5 grid gap-4 sm:grid-cols-2">
                    @foreach ($photoList as $photo)
                        <li wire:key="photo-{{ $photo->id }}" class="overflow-hidden rounded-2xl ring-1 ring-stone-200">
                            <img src="{{ $photo->url() }}" alt="{{ $photo->caption ?: __('settings.branding.photo_alt', ['position' => $loop->iteration]) }}"
                                 class="aspect-[4/3] w-full bg-stone-100 object-cover" loading="lazy">
                            <div class="flex flex-col gap-3 p-3">
                                <x-ui.input wire:model="captions.{{ $photo->id }}" wire:blur="saveCaption({{ $photo->id }})"
                                            :label="__('settings.branding.caption')" :placeholder="__('settings.branding.caption_placeholder')"
                                            maxlength="150" />
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex gap-1">
                                        <x-ui.button variant="secondary" size="sm" wire:click="movePhoto({{ $photo->id }}, 'up')"
                                                     :disabled="$loop->first" class="min-w-11 sm:min-w-9" aria-label="{{ __('settings.branding.move_up_label', ['position' => $loop->iteration]) }}">↑</x-ui.button>
                                        <x-ui.button variant="secondary" size="sm" wire:click="movePhoto({{ $photo->id }}, 'down')"
                                                     :disabled="$loop->last" class="min-w-11 sm:min-w-9" aria-label="{{ __('settings.branding.move_down_label', ['position' => $loop->iteration]) }}">↓</x-ui.button>
                                    </div>
                                    <x-ui.button variant="ghost" size="sm"
                                                 wire:click="deletePhoto({{ $photo->id }})"
                                                 wire:confirm="{{ __('settings.branding.delete_photo_confirm') }}"
                                                 aria-label="{{ __('settings.branding.delete_photo_label', ['position' => $loop->iteration]) }}">
                                        {{ __('settings.branding.delete_photo') }}
                                    </x-ui.button>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    </div>
</div>
