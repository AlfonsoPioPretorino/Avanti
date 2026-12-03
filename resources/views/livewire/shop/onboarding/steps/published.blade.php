<x-ui.card>
    <div class="flex flex-col items-center gap-4 py-6 text-center" role="status">
        <span class="flex size-14 items-center justify-center rounded-full bg-green-100 text-2xl text-green-800" aria-hidden="true">✓</span>
        <h2 class="text-xl font-bold text-ink">{{ __('onboarding.published.title') }}</h2>
        <p class="max-w-md text-stone-600">{{ __('onboarding.published.text') }}</p>
        <div class="flex w-full max-w-md flex-col gap-1.5 text-left">
            <span class="text-sm font-medium text-ink">{{ __('onboarding.published.url_label') }}</span>
            <a href="{{ $publicUrl }}" class="rounded-xl bg-stone-50 px-3.5 py-2.5 text-sm font-medium break-all text-brand-700 ring-1 ring-stone-200 hover:underline">{{ $publicUrl }}</a>
        </div>
        <div class="flex flex-wrap justify-center gap-3">
            <x-ui.button :href="route('shop.qr.index', ['shop' => $shop])">{{ __('onboarding.published.qr') }}</x-ui.button>
            <x-ui.button :href="route('shop.dashboard', ['shop' => $shop])" variant="secondary">{{ __('onboarding.published.dashboard') }}</x-ui.button>
        </div>
    </div>
</x-ui.card>
