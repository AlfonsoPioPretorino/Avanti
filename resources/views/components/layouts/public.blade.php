@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title, 'themeColor' => '#FBF5EE'])
</head>
<body class="flex min-h-dvh flex-col bg-cream font-sans text-ink">
    <a href="#main"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:font-semibold focus:text-brand-700 focus:shadow-lg">
        {{ __('ui.skip_to_content') }}
    </a>

    <header class="border-b border-stone-200/70">
        <div class="mx-auto flex max-w-[1100px] items-center justify-between gap-4 px-4 py-3 sm:px-6">
            <a href="{{ url('/') }}" class="inline-flex rounded-lg" aria-label="{{ __('ui.logo_home') }}">
                <img src="{{ asset('images/brand/avanti-logo.svg') }}" alt="" width="126" height="40" class="h-9 w-auto sm:h-10">
            </a>
            <div class="flex items-center gap-2">
                @isset($header)
                    <div {{ $header->attributes->class('flex items-center gap-2') }}>{{ $header }}</div>
                @endisset

                <nav aria-label="{{ __('ui.nav.main') }}" class="flex items-center gap-2">
                    @auth
                        <div x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false" class="relative">
                            <button type="button" x-on:click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="account-menu"
                                    class="inline-flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-ink hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                                <span class="sr-only">{{ __('auth.nav.account') }}:</span>
                                <span>{{ auth()->user()->first_name }}</span>
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
                            </button>
                            <div id="account-menu" x-cloak x-show="open" x-transition.opacity
                                 class="absolute right-0 z-40 mt-2 w-60 overflow-hidden rounded-xl bg-white py-1 shadow-lg ring-1 ring-stone-200">
                                @php($myShops = auth()->user()->shops()->orderBy('name')->get(['shops.id', 'shops.name', 'shops.slug']))
                                @if ($myShops->isNotEmpty())
                                    <p class="px-4 pt-2 pb-1 text-xs font-semibold tracking-wide text-stone-600 uppercase">{{ __('onboarding.nav.my_shops') }}</p>
                                    @foreach ($myShops as $myShop)
                                        <a href="{{ route('shop.dashboard', ['shop' => $myShop->slug]) }}" class="block truncate px-4 py-2 text-sm text-ink hover:bg-stone-50">{{ $myShop->name }}</a>
                                    @endforeach
                                @endif
                                <a href="{{ route('shops.create') }}" class="block px-4 py-2 text-sm font-medium text-brand-700 hover:bg-stone-50">+ {{ __('onboarding.nav.create_shop') }}</a>
                                <div class="my-1 border-t border-stone-200" role="presentation"></div>
                                <a href="{{ route('account.profile') }}" class="block px-4 py-2 text-sm text-ink hover:bg-stone-50">{{ __('auth.nav.profile') }}</a>
                                <a href="{{ route('account.password') }}" class="block px-4 py-2 text-sm text-ink hover:bg-stone-50">{{ __('auth.nav.password') }}</a>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-ink hover:bg-stone-50">{{ __('auth.nav.logout') }}</button>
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
            <p>{{ __('ui.footer.made_in') }}</p>
        </div>
    </footer>

    <x-ui.toast />

    @livewireScripts
</body>
</html>
