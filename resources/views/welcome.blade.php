<x-layouts.public>
    <section class="flex flex-col items-center gap-6 py-12 text-center sm:py-20">
        <img src="{{ asset('images/brand/avanti-logo.svg') }}" alt="{{ __('ui.logo_alt') }}" width="252" height="80" class="h-16 w-auto sm:h-20">
        <h1 class="max-w-xl text-2xl font-semibold tracking-tight text-balance sm:text-3xl">
            {{ __('ui.home_page.tagline') }}
        </h1>
        <p class="text-stone-600">{{ __('ui.home_page.coming_soon') }}</p>
    </section>
</x-layouts.public>
