{{--
    Public & customer layout. SEO props (all optional): description, canonical, og-image (absolute URL),
    og-type, robots. Private areas (/account) are noindex by default.
--}}
@props([
    'title' => null,
    'description' => null,
    'canonical' => null,
    'ogImage' => null,
    'ogType' => 'website',
    'robots' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', [
        'title' => $title,
        'themeColor' => '#FBF5EE',
        'description' => $description,
        'canonical' => $canonical,
        'ogImage' => $ogImage,
        'ogType' => $ogType,
        'robots' => $robots ?? (request()->is('account', 'account/*') ? 'noindex, nofollow' : null),
    ])
</head>
<body class="flex min-h-dvh flex-col bg-cream font-sans text-ink">
    <a href="#main"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:font-semibold focus:text-brand-700 focus:shadow-lg">
        {{ __('ui.skip_to_content') }}
    </a>

    <header class="border-b border-stone-200/70">
        <div class="mx-auto flex max-w-[1100px] items-center justify-between gap-3 px-4 py-3 sm:gap-4 sm:px-6">
            <a href="{{ url('/') }}" class="inline-flex rounded-lg" aria-label="{{ __('ui.logo_home') }}">
                {{-- Icon only on narrow phones so the header fits 320px with the login/register actions. --}}
                <img src="{{ asset('images/brand/avanti-icon.svg') }}" alt="" width="36" height="36" class="size-9 sm:hidden">
                <img src="{{ asset('images/brand/avanti-logo.svg') }}" alt="" width="126" height="40" class="hidden h-10 w-auto sm:block">
            </a>
            <div class="flex items-center gap-2">
                @isset($header)
                    <div {{ $header->attributes->class('flex items-center gap-2') }}>{{ $header }}</div>
                @endisset

                <nav aria-label="{{ __('ui.nav.main') }}" class="flex items-center gap-1 sm:gap-2">
                    <a href="{{ route('search') }}" @if (request()->routeIs('search', 'categories.show')) aria-current="page" @endif
                       class="inline-flex min-h-11 min-w-11 items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold text-ink hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 aria-[current=page]:text-brand-700">
                        <svg class="size-5 sm:size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" stroke-linecap="round" /></svg>
                        <span class="sr-only sm:not-sr-only">{{ __('public.nav.search') }}</span>
                    </a>
                    @auth
                        <div x-data="{ open: false, close(focus) { if (! this.open) return; this.open = false; if (focus) this.$refs.toggle.focus() } }"
                             x-on:keydown.escape.window="close(true)" x-on:click.outside="close(false)"
                             x-on:focusout="if (! $el.contains($event.relatedTarget)) close(false)" class="relative">
                            <button type="button" x-ref="toggle" x-on:click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="account-menu"
                                    class="inline-flex min-h-11 items-center gap-2 rounded-xl px-2 py-2 text-sm font-semibold text-ink hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 sm:px-3">
                                <x-ui.avatar :user="auth()->user()" size="sm" decorative data-test="account-avatar" />
                                <span class="sr-only">{{ __('auth.nav.account') }}:</span>
                                <span class="max-w-28 truncate sm:max-w-none">{{ auth()->user()->first_name }}</span>
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
                            </button>
                            <div id="account-menu" x-cloak x-show="open" x-transition.opacity
                                 class="absolute right-0 z-40 mt-2 w-60 overflow-hidden rounded-xl bg-white py-1 shadow-lg ring-1 ring-stone-200">
                                @php($myShops = auth()->user()->shops()->orderBy('name')->get(['shops.id', 'shops.name', 'shops.slug']))
                                @if ($myShops->isNotEmpty())
                                    <p class="px-4 pt-2 pb-1 text-xs font-semibold tracking-wide text-stone-600 uppercase">{{ __('onboarding.nav.manage_shops') }}</p>
                                    @foreach ($myShops as $myShop)
                                        <a href="{{ route('shop.dashboard', ['shop' => $myShop->slug]) }}" class="block truncate px-4 py-3 text-sm sm:py-2 text-ink hover:bg-stone-50">{{ $myShop->name }}</a>
                                    @endforeach
                                @endif
                                <a href="{{ route('shops.create') }}" class="block px-4 py-3 text-sm sm:py-2 font-medium text-brand-700 hover:bg-stone-50">+ {{ __('onboarding.nav.create_shop') }}</a>
                                <div class="my-1 border-t border-stone-200" role="presentation"></div>
                                <a href="{{ route('account.profile') }}" class="block px-4 py-3 text-sm sm:py-2 text-ink hover:bg-stone-50">{{ __('auth.nav.profile') }}</a>
                                <a href="{{ route('account.password') }}" class="block px-4 py-3 text-sm sm:py-2 text-ink hover:bg-stone-50">{{ __('auth.nav.password') }}</a>
                                {{-- Customer area links, each shown once its route exists (Phase 4 branches merge independently). --}}
                                @foreach (['account.appointments.index' => 'appointments', 'account.favourites' => 'favourites', 'account.privacy' => 'privacy'] as $accountRoute => $accountLabel)
                                    @if (\Illuminate\Support\Facades\Route::has($accountRoute))
                                        <a href="{{ route($accountRoute) }}" data-account-link="{{ $accountRoute }}" class="block px-4 py-3 text-sm sm:py-2 text-ink hover:bg-stone-50">{{ __('public.account_menu.'.$accountLabel) }}</a>
                                    @endif
                                @endforeach
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="block w-full px-4 py-3 text-left text-sm sm:py-2 text-ink hover:bg-stone-50">{{ __('auth.nav.logout') }}</button>
                                </form>
                            </div>
                        </div>
                    @else
                        <x-ui.button :href="route('login')" variant="ghost" size="sm">{{ __('auth.nav.login') }}</x-ui.button>
                        <x-ui.button :href="route('register')" size="sm">{{ __('auth.nav.register') }}</x-ui.button>
                    @endauth
                </nav>
            </div>
        </div>
    </header>

    <main id="main" tabindex="-1" class="mx-auto w-full max-w-[1100px] flex-1 px-4 py-6 focus:outline-none sm:px-6 sm:py-10">
        {{ $slot }}
    </main>

    <footer class="border-t border-stone-200/70">
        <div class="mx-auto flex max-w-[1100px] flex-col gap-1 px-4 py-6 text-sm text-stone-600 sm:flex-row sm:justify-between sm:px-6">
            <p>{{ __('ui.footer.copyright', ['year' => now()->year]) }}</p>
            <nav aria-label="{{ __('public.nav.footer') }}" class="flex flex-wrap gap-x-4 gap-y-0 sm:gap-y-1">
                <a href="{{ route('search') }}" class="inline-flex min-h-11 items-center underline-offset-2 hover:underline sm:min-h-0">{{ __('public.nav.search') }}</a>
                <a href="{{ route('legal.terms') }}" class="inline-flex min-h-11 items-center underline-offset-2 hover:underline sm:min-h-0">{{ __('public.nav.terms') }}</a>
                <a href="{{ route('legal.privacy') }}" class="inline-flex min-h-11 items-center underline-offset-2 hover:underline sm:min-h-0">{{ __('public.nav.privacy') }}</a>
            </nav>
            <p>{{ __('ui.footer.made_in') }}</p>
        </div>
    </footer>

    @if (config('avanti.feedback.enabled'))
        {{-- Pilot feedback button + form (docs/10-PILOT-FEEDBACK.md). --}}
        <livewire:feedback.report-widget />
    @endif

    <x-ui.toast />

    @livewireScripts
</body>
</html>
