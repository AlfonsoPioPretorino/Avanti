@php($fileButton = 'inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-white px-3 py-1.5 text-sm font-semibold text-ink ring-1 ring-stone-300 ring-inset hover:bg-stone-50 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand-700')

<div class="grid gap-8">
    <p class="text-sm text-stone-600">{{ __('onboarding.branding.intro') }} {{ __('settings.branding.upload_hint') }}</p>

    <section aria-labelledby="wizard-logo-heading" class="flex flex-wrap items-center gap-5">
        <div class="flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-stone-100 ring-1 ring-stone-200">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="" class="size-full object-contain">
            @else
                <span class="px-2 text-center text-xs text-stone-600">{{ __('settings.branding.no_logo') }}</span>
            @endif
        </div>
        <div class="flex flex-col gap-2">
            <h2 id="wizard-logo-heading" class="text-sm font-semibold text-ink">{{ __('settings.branding.logo') }}</h2>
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

    <section aria-labelledby="wizard-cover-heading" class="flex flex-col gap-3">
        <h2 id="wizard-cover-heading" class="text-sm font-semibold text-ink">{{ __('settings.branding.cover') }}</h2>
        <div class="flex aspect-[8/3] w-full items-center justify-center overflow-hidden rounded-2xl bg-stone-100 ring-1 ring-stone-200">
            @if ($coverUrl)
                <img src="{{ $coverUrl }}" alt="" class="size-full object-cover">
            @else
                <span class="text-sm text-stone-600">{{ __('settings.branding.no_cover') }}</span>
            @endif
        </div>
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

    <section aria-labelledby="wizard-accent-heading" class="flex flex-col gap-3">
        <h2 id="wizard-accent-heading" class="text-sm font-semibold text-ink">{{ __('settings.branding.accent') }}</h2>
        <p class="text-sm text-stone-600">{{ __('settings.branding.accent_hint') }}</p>
        <div class="flex flex-wrap items-end gap-4">
            <div class="flex flex-col gap-1.5">
                <label for="wizard-accent-picker" class="text-sm font-medium text-ink">{{ __('settings.branding.accent_picker') }}</label>
                <input id="wizard-accent-picker" type="color" value="{{ $accentPicker }}" wire:model.live.debounce.200ms="accentColor"
                       class="h-11 w-16 cursor-pointer rounded-xl border border-stone-300 bg-white p-1">
            </div>
            <div class="w-40">
                <x-ui.input wire:model.live.debounce.400ms="accentColor" :label="__('settings.branding.accent_hex')"
                            placeholder="#C2372E" maxlength="7" class="font-mono uppercase" />
            </div>
            <span class="inline-flex items-center justify-center rounded-xl px-4 py-2.5 text-sm font-semibold text-white shadow-sm"
                  style="background-color: {{ $accentPreview }}">{{ __('settings.branding.accent_preview_button') }}</span>
        </div>
    </section>
</div>
