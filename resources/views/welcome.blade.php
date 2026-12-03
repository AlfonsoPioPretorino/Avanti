<x-layouts.public>
    <section class="flex flex-col items-center gap-6 py-12 text-center sm:py-20">
        <img src="{{ asset('images/brand/avanti-logo.svg') }}" alt="{{ __('ui.logo_alt') }}" width="252" height="80" class="h-16 w-auto sm:h-20">
        <h1 class="max-w-xl text-2xl font-semibold tracking-tight text-balance sm:text-3xl">
            {{ __('ui.home_page.tagline') }}
        </h1>
        <p class="text-stone-600">{{ __('ui.home_page.coming_soon') }}</p>
    </section>

    <section aria-labelledby="business-cta" class="mx-auto mb-8 max-w-2xl rounded-2xl bg-white px-6 py-6 text-center shadow-sm ring-1 ring-stone-200">
        <h2 id="business-cta" class="text-lg font-semibold text-ink">{{ __('onboarding.home.cta_title') }}</h2>
        <p class="mt-1 text-sm text-stone-600">{{ __('onboarding.home.cta_text') }}</p>
        <div class="mt-4">
            {{-- Guests register first; shops.create requires a verified account. --}}
            <x-ui.button :href="auth()->check() ? route('shops.create') : route('register')" variant="secondary">
                {{ __('onboarding.home.cta_button') }}
            </x-ui.button>
        </div>
    </section>
</x-layouts.public>
