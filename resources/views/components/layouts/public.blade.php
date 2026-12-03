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
            @isset($header)
                <div {{ $header->attributes->class('flex items-center gap-2') }}>{{ $header }}</div>
            @endisset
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
