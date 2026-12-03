@props(['title' => null, 'shopName' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title, 'themeColor' => '#FFFFFF'])
</head>
<body class="min-h-dvh bg-white font-sans text-ink">
    <a href="#main"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:font-semibold focus:text-brand-700 focus:shadow-lg">
        {{ __('ui.skip_to_content') }}
    </a>

    @php($navItems = isset($nav) && $nav->isNotEmpty() ? $nav : null)

    <div class="md:flex">
        {{-- Sidebar (desktop) --}}
        <aside class="hidden md:sticky md:top-0 md:flex md:h-dvh md:w-60 md:shrink-0 md:flex-col md:border-r md:border-stone-200 md:bg-stone-50">
            <div class="px-5 py-5">
                <a href="{{ url('/') }}" class="inline-flex rounded-lg" aria-label="{{ __('ui.logo_home') }}">
                    <img src="{{ asset('images/brand/avanti-logo.svg') }}" alt="" width="113" height="36" class="h-9 w-auto">
                </a>
                @if ($shopName)
                    <p class="mt-3 truncate text-sm font-semibold text-stone-700">{{ $shopName }}</p>
                @endif
            </div>
            <nav aria-label="{{ __('ui.nav.shop') }}" class="flex-1 overflow-y-auto px-3">
                <ul class="flex flex-col gap-1">
                    @if ($navItems) {{ $navItems }} @else @include('partials.shop-nav-placeholder') @endif
                </ul>
            </nav>
        </aside>

        <div class="flex min-h-dvh min-w-0 flex-1 flex-col">
            {{-- Top bar (mobile) --}}
            <header class="flex items-center justify-between gap-3 border-b border-stone-200 px-4 py-3 md:hidden">
                <a href="{{ url('/') }}" class="inline-flex rounded-lg" aria-label="{{ __('ui.logo_home') }}">
                    <img src="{{ asset('images/brand/avanti-icon.svg') }}" alt="" width="32" height="32" class="size-8">
                </a>
                @if ($shopName)
                    <p class="truncate text-sm font-semibold text-stone-700">{{ $shopName }}</p>
                @endif
            </header>

            @isset($header)
                <div {{ $header->attributes->class('border-b border-stone-200 px-4 py-4 sm:px-6') }}>{{ $header }}</div>
            @endisset

            <main id="main" tabindex="-1" class="flex-1 px-4 py-6 pb-24 focus:outline-none sm:px-6 md:pb-6">
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Bottom nav (mobile) --}}
    <nav aria-label="{{ __('ui.nav.shop') }}"
         class="fixed inset-x-0 bottom-0 z-30 border-t border-stone-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden">
        <ul class="flex justify-around">
            @if ($navItems) {{ $navItems }} @else @include('partials.shop-nav-placeholder') @endif
        </ul>
    </nav>

    <x-ui.toast />

    @livewireScripts
</body>
</html>
