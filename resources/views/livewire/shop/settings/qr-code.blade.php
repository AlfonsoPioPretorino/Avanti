<div class="mx-auto max-w-3xl">
    @include('livewire.shop.settings.partials.tabs', ['current' => 'shop.qr.index'])

    <x-ui.card>
        <x-slot:header>{{ __('settings.qr.title') }}</x-slot:header>

        <p class="mb-6 text-sm text-stone-600">{{ __('settings.qr.intro') }}</p>

        <div class="grid items-start gap-6 sm:grid-cols-[240px_1fr]">
            <img src="{{ $qrPreview }}" alt="{{ __('settings.qr.preview_alt', ['name' => $shop->name]) }}"
                 width="240" height="240" class="mx-auto size-60 rounded-xl ring-1 ring-stone-200">

            <div class="flex flex-col gap-5">
                <div>
                    <p class="text-sm font-medium text-ink">{{ __('settings.qr.encodes') }}</p>
                    <p class="mt-1 font-mono text-sm break-all text-stone-700">{{ $qrUrl }}</p>
                </div>

                <ul class="flex flex-col gap-3">
                    @foreach ($formats as $format)
                        <li class="flex flex-wrap items-center justify-between gap-3 rounded-xl px-4 py-3 ring-1 ring-stone-200">
                            <div>
                                <p class="text-sm font-semibold text-ink">{{ __('settings.qr.download_'.$format) }}</p>
                                <p class="text-sm text-stone-600">{{ __('settings.qr.download_'.$format.'_hint') }}</p>
                            </div>
                            <x-ui.button variant="secondary" size="sm" download
                                         :href="route('shop.qr.download', ['shop' => $shop, 'format' => $format])">
                                {{ __('settings.qr.download') }}
                                <span class="sr-only">{{ __('settings.qr.download_'.$format) }}</span>
                            </x-ui.button>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </x-ui.card>
</div>
