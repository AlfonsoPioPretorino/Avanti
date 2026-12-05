<x-layouts.public :description="__('public.home.meta_description')">
    {{-- Hero + search. The gradient is decorative only (white text on it fails AA). --}}
    <section aria-labelledby="home-title" class="relative isolate -mx-4 -mt-6 overflow-hidden px-4 pt-10 pb-12 sm:-mx-6 sm:-mt-10 sm:px-6 sm:pt-16 sm:pb-16">
        <div class="bg-brand-gradient absolute -top-24 -right-24 -z-10 size-72 rounded-full opacity-20 blur-3xl sm:size-96" aria-hidden="true"></div>
        <div class="bg-brand-gradient absolute -bottom-32 -left-24 -z-10 size-72 rounded-full opacity-10 blur-3xl" aria-hidden="true"></div>

        <div class="mx-auto flex max-w-3xl flex-col items-center gap-4 text-center">
            <span class="bg-brand-gradient h-1.5 w-16 rounded-full" aria-hidden="true"></span>
            <h1 id="home-title" class="text-3xl font-bold tracking-tight text-balance sm:text-5xl">{{ __('public.home.title') }}</h1>
            <p class="max-w-xl text-base text-stone-700 sm:text-lg">{{ __('ui.home_page.tagline') }}</p>
        </div>

        <form method="GET" action="{{ route('search') }}" role="search" aria-label="{{ __('search.form_label') }}"
              class="mx-auto mt-8 grid max-w-3xl gap-3 rounded-2xl bg-white p-4 shadow-lg ring-1 ring-stone-200 sm:grid-cols-[1.6fr_1fr_auto] sm:items-end sm:p-5">
            <x-ui.input name="q" id="home-q" type="search" :label="__('search.fields.q')" :placeholder="__('search.fields.q_placeholder')" maxlength="100" autocomplete="off" />
            <x-ui.input name="citta" id="home-citta" type="search" :label="__('search.fields.city')" :placeholder="__('search.fields.city_placeholder')" maxlength="100" autocomplete="address-level2" />
            <x-ui.button type="submit" size="lg" class="sm:mb-px sm:py-2.5">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" stroke-linecap="round" /></svg>
                {{ __('search.submit') }}
            </x-ui.button>
        </form>
    </section>

    {{-- Logged-in users: their favourite shops that can be booked (HomeController::favourites) --}}
    @if ($favourites->isNotEmpty())
        <section aria-labelledby="favourites-title" class="py-6 sm:py-10" data-home-favourites>
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id="favourites-title" class="text-xl font-semibold tracking-tight sm:text-2xl">{{ __('public.home.favourites_title') }}</h2>
                @if ($moreFavourites)
                    <a href="{{ route('account.favourites') }}" class="text-sm font-semibold text-brand-700 underline-offset-2 hover:underline" data-home-favourites-all>{{ __('public.home.favourites_all') }}</a>
                @endif
            </div>
            <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($favourites as $shop)
                    @php($logo = $favouriteLogos[$shop->id] ?? null)
                    <li>
                        <article class="relative flex h-full items-center gap-3 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-stone-200 transition focus-within:ring-2 focus-within:ring-brand-700 hover:shadow-md sm:p-4">
                            @if ($logo)
                                <img src="{{ $logo }}" alt="" width="56" height="56" loading="lazy" class="size-14 shrink-0 rounded-xl object-cover ring-1 ring-stone-200">
                            @else
                                <span class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-xl font-semibold text-brand-700" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop->name, 0, 1)) }}</span>
                            @endif
                            <div class="min-w-0 flex-1">
                                <h3 class="line-clamp-2 font-semibold leading-snug">
                                    <a href="{{ route('shops.show', $shop) }}" class="after:absolute after:inset-0 after:rounded-2xl focus:outline-none">{{ $shop->name }}</a>
                                </h3>
                                <p class="truncate text-sm text-stone-600">{{ collect([$shop->category?->name, $shop->city])->filter()->implode(' · ') }}</p>
                                @include('public.partials.rating-summary', ['summary' => \App\Domain\Ratings\RatingSummary::for($shop)])
                            </div>
                            {{-- Above the card's stretched link, so it books directly. --}}
                            <x-ui.button :href="route('booking.create', ['shop' => $shop])" size="sm" class="relative z-10 shrink-0"
                                         aria-label="{{ __('public.home.favourites_book_label', ['name' => $shop->name]) }}">
                                {{ __('public.shop.book') }}
                            </x-ui.button>
                        </article>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Categories --}}
    @if ($categories->isNotEmpty())
        <section aria-labelledby="categories-title" class="py-6 sm:py-10">
            <h2 id="categories-title" class="text-xl font-semibold tracking-tight sm:text-2xl">{{ __('public.home.categories_title') }}</h2>
            <ul class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($categories as $category)
                    <li>
                        <a href="{{ route('search', ['categoria' => $category->slug]) }}" data-category="{{ $category->slug }}"
                           class="group flex h-full items-center gap-3 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-stone-200 transition hover:shadow-md hover:ring-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 sm:p-4">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-lg font-semibold text-brand-700 group-hover:bg-brand-100" aria-hidden="true">{{ mb_strtoupper(mb_substr($category->name, 0, 1)) }}</span>
                            <span class="text-sm font-semibold text-ink sm:text-base">{{ $category->name }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- How it works --}}
    <section aria-labelledby="how-title" class="py-6 sm:py-10">
        <h2 id="how-title" class="text-xl font-semibold tracking-tight sm:text-2xl">{{ __('public.home.how_title') }}</h2>
        <ol class="mt-4 grid gap-4 sm:grid-cols-3">
            @foreach (['search', 'choose', 'book'] as $step)
                <li class="flex gap-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
                    <span class="bg-brand-gradient flex size-10 shrink-0 items-center justify-center rounded-full text-lg font-bold text-ink" aria-hidden="true">
                        <span class="flex size-8 items-center justify-center rounded-full bg-white">{{ $loop->iteration }}</span>
                    </span>
                    <div>
                        <h3 class="font-semibold">
                            <span class="sr-only">{{ __('public.home.step', ['number' => $loop->iteration]) }}:</span>
                            {{ __('public.home.steps.'.$step.'.title') }}
                        </h3>
                        <p class="mt-1 text-sm text-stone-600">{{ __('public.home.steps.'.$step.'.text') }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- For businesses --}}
    <section aria-labelledby="business-cta" class="my-6 overflow-hidden rounded-2xl bg-ink text-white sm:my-10">
        <div class="bg-brand-gradient h-1.5" aria-hidden="true"></div>
        <div class="flex flex-col gap-4 px-6 py-8 sm:flex-row sm:items-center sm:justify-between sm:px-10">
            <div>
                <h2 id="business-cta" class="text-xl font-semibold">{{ __('onboarding.home.cta_title') }}</h2>
                <p class="mt-1 max-w-xl text-sm text-stone-200">{{ __('onboarding.home.cta_text') }}</p>
            </div>
            {{-- Guests register first; shops.create requires a verified account. --}}
            <x-ui.button :href="auth()->check() ? route('shops.create') : route('register')" variant="secondary" size="lg" class="shrink-0 focus-visible:outline-white">
                {{ __('onboarding.home.cta_button') }}
            </x-ui.button>
        </div>
    </section>
</x-layouts.public>
