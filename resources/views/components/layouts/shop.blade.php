@props(['title' => null, 'shopName' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title, 'themeColor' => '#FFFFFF', 'robots' => 'noindex, nofollow'])
</head>
<body class="min-h-dvh bg-white font-sans text-ink">
    <a href="#main"
       class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:font-semibold focus:text-brand-700 focus:shadow-lg">
        {{ __('ui.skip_to_content') }}
    </a>

    @php($currentShop = app(\App\Domain\Tenancy\CurrentShop::class))
    @if ($currentShop->isImpersonated() && $currentShop->get())
        {{-- Super Admin impersonation (App\Domain\Tenancy\Impersonation): always visible, ends with "Termina". --}}
        <div role="status" data-impersonation-banner
             class="sticky top-0 z-40 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-amber-300 px-4 py-2 text-center text-sm font-semibold text-ink">
            <p>{{ __('shop.impersonation.banner', ['shop' => $currentShop->get()->name]) }}</p>
            <form method="POST" action="{{ route('admin.impersonation.stop') }}">
                @csrf
                <button type="submit"
                        class="rounded-lg bg-ink px-3 py-1 text-white hover:bg-ink/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink">
                    {{ __('shop.impersonation.stop') }}
                </button>
            </form>
        </div>
    @endif

    @php($navItems = isset($nav) && $nav->isNotEmpty() ? $nav : null)
    {{-- Requests waiting for confirmation: badge on "Richieste" (sidebar and bottom nav), one query per page. --}}
    @php($pendingCount = $currentShop->get() ? \App\Domain\Calendar\PendingRequests::countFor($currentShop->get(), auth()->user()) : 0)

    <div class="md:flex">
        {{-- Sidebar (desktop) --}}
        <aside class="hidden md:sticky md:top-0 md:flex md:h-dvh md:w-60 md:shrink-0 md:flex-col md:border-r md:border-stone-200 md:bg-stone-50">
            <div class="px-5 py-5">
                <a href="{{ $currentShop->get() ? route('shop.dashboard', ['shop' => $currentShop->get()->slug]) : url('/') }}" class="inline-flex rounded-lg" aria-label="{{ $currentShop->get() ? __('shop.switcher.logo') : __('ui.logo_home') }}">
                    <img src="{{ asset('images/brand/avanti-logo.svg') }}" alt="" width="113" height="36" class="h-9 w-auto">
                </a>
                @if ($shopName)
                    <p class="mt-3 truncate text-sm font-semibold text-stone-700">{{ $shopName }}</p>
                @endif
            </div>
            <nav aria-label="{{ __('ui.nav.shop') }}" class="flex-1 overflow-y-auto px-3">
                <ul class="flex flex-col gap-1">
                    @if ($navItems) {{ $navItems }} @else @include('partials.shop-nav') @endif
                </ul>
            </nav>
            <div class="border-t border-stone-200 p-3">
                <x-account-switcher placement="sidebar" />
            </div>
        </aside>

        <div class="flex min-h-dvh min-w-0 flex-1 flex-col">
            {{-- Top bar (mobile) --}}
            <header class="flex items-center justify-between gap-3 border-b border-stone-200 px-4 py-3 md:hidden">
                <a href="{{ $currentShop->get() ? route('shop.dashboard', ['shop' => $currentShop->get()->slug]) : url('/') }}" class="inline-flex rounded-lg" aria-label="{{ $currentShop->get() ? __('shop.switcher.logo') : __('ui.logo_home') }}">
                    <img src="{{ asset('images/brand/avanti-icon.svg') }}" alt="" width="32" height="32" class="size-8">
                </a>
                @if ($shopName)
                    <p class="min-w-0 flex-1 truncate text-sm font-semibold text-stone-700">{{ $shopName }}</p>
                @endif
                <x-account-switcher placement="header" />
            </header>

            {{-- Appointments during an absence or a closure: on every shop page until they are dealt with. --}}
            @if ($currentShop->get() && auth()->check())
                <livewire:shop.unavailable-appointments-banner :shop="$currentShop->get()" />
            @endif

            @isset($header)
                <div {{ $header->attributes->class('border-b border-stone-200 px-4 py-4 sm:px-6') }}>{{ $header }}</div>
            @endisset

            <main id="main" tabindex="-1" class="flex-1 px-4 py-6 pb-24 focus:outline-none sm:px-6 md:pb-6">
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Bottom nav (mobile) --}}
    <nav aria-label="{{ __('ui.nav.shop') }}" data-feedback-avoid
         class="fixed inset-x-0 bottom-0 z-30 border-t border-stone-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden">
        <ul class="flex justify-around">
            @if ($navItems) {{ $navItems }} @else @include('partials.shop-nav', ['placement' => 'bottom']) @endif
        </ul>
    </nav>

    @if (config('avanti.feedback.enabled'))
        {{-- Pilot feedback button + form (docs/10-PILOT-FEEDBACK.md). --}}
        <livewire:feedback.report-widget />
    @endif

    <x-ui.toast />

    @livewireScripts
</body>
</html>
