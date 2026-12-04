{{--
    Standalone error page layout (docs/06-UI-GUIDELINES.md). It must render when the database, the
    session, auth, Livewire or the Vite build are unavailable (500/503, and 404 for routes outside the
    `web` group): only inline CSS, static brand files, url()/route() and translations. No @vite, no
    auth(), no csrf_token(), no Livewire.

    Variables: $code (int), $title, $message, $detail (optional, shown under the message),
    $actions (list of 'home' | 'back' | 'search' | 'reload'), $searchForm (bool).
--}}
@php
    $actions ??= ['home', 'back'];
    $searchForm ??= false;
    $detail ??= null;
    $homeUrl = url('/');
    $searchUrl = \Illuminate\Support\Facades\Route::has('search') ? route('search') : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#FBF5EE">
    <title>{{ $title }}{{ __('ui.title_suffix') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            margin: 0; min-height: 100vh; min-height: 100dvh; display: flex; flex-direction: column;
            background: #FBF5EE; color: #1E2340; line-height: 1.5;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        a { color: #C2372E; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
        .header { padding: 12px 16px; border-bottom: 1px solid rgba(214, 211, 209, .7); }
        .header-inner, .footer-inner { max-width: 1100px; margin: 0 auto; }
        .logo { display: inline-flex; border-radius: 8px; }
        .logo img { display: block; height: 36px; width: auto; }
        main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 32px 16px 48px; }
        main:focus { outline: none; }
        .card {
            width: 100%; max-width: 560px; background: #fff; border-radius: 16px; padding: 32px 24px;
            box-shadow: 0 1px 2px rgba(30, 35, 64, .06), 0 8px 24px rgba(30, 35, 64, .06); text-align: center;
        }
        .code {
            display: inline-block; margin: 0 0 8px; font-size: 64px; line-height: 1; font-weight: 800; letter-spacing: -.02em;
            background: linear-gradient(135deg, #F47B45, #D9433A); -webkit-background-clip: text; background-clip: text; color: transparent;
        }
        h1 { margin: 8px 0 12px; font-size: 24px; line-height: 1.25; font-weight: 700; }
        p { margin: 0 0 12px; color: #57534E; }
        .detail { color: #1E2340; font-weight: 600; }
        .actions { display: flex; flex-wrap: wrap; gap: 12px; justify-content: center; margin-top: 24px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 18px;
            border-radius: 12px; font-weight: 600; font-size: 15px; text-decoration: none; border: 1px solid transparent; cursor: pointer;
            font-family: inherit;
        }
        .btn-primary { background: #C2372E; color: #fff; }
        .btn-primary:hover { background: #A12D26; }
        .btn-secondary { background: #fff; color: #1E2340; border-color: #D6D3D1; }
        .btn-secondary:hover { background: #F5F5F4; }
        a:focus-visible, button:focus-visible, input:focus-visible { outline: 2px solid #C2372E; outline-offset: 2px; }
        .search { margin-top: 24px; text-align: left; }
        .search label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 6px; }
        .search-row { display: flex; gap: 8px; }
        .search input {
            flex: 1; min-width: 0; min-height: 44px; padding: 10px 12px; border: 1px solid #A8A29E; border-radius: 12px;
            font: inherit; color: #1E2340; background: #fff;
        }
        footer { padding: 16px; font-size: 14px; color: #57534E; border-top: 1px solid rgba(214, 211, 209, .7); text-align: center; }
        @media (min-width: 640px) {
            .card { padding: 40px 40px; }
            .code { font-size: 80px; }
            h1 { font-size: 28px; }
        }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; } }
    </style>
</head>
<body>
    <header class="header">
        <div class="header-inner">
            <a href="{{ $homeUrl }}" class="logo" aria-label="{{ __('errors.logo_home') }}">
                <img src="{{ asset('images/brand/avanti-logo.svg') }}" alt="" width="126" height="40">
            </a>
        </div>
    </header>

    <main id="main" tabindex="-1">
        <section class="card" aria-labelledby="error-title">
            <p class="code" aria-hidden="true">{{ $code }}</p>
            <h1 id="error-title"><span class="sr-only">{{ __('errors.code', ['code' => $code]) }}: </span>{{ $title }}</h1>
            <p>{{ $message }}</p>
            @if ($detail !== null && $detail !== '')
                <p class="detail">{{ $detail }}</p>
            @endif

            @if ($searchForm && $searchUrl !== null)
                <form class="search" method="GET" action="{{ $searchUrl }}" role="search">
                    <label for="error-search">{{ __('errors.actions.search_label') }}</label>
                    <div class="search-row">
                        <input id="error-search" type="search" name="q" placeholder="{{ __('errors.actions.search_placeholder') }}" autocomplete="off">
                        <button type="submit" class="btn btn-primary">{{ __('errors.actions.search_submit') }}</button>
                    </div>
                </form>
            @endif

            <div class="actions">
                @foreach ($actions as $action)
                    @switch($action)
                        @case('home')
                            <a href="{{ $homeUrl }}" class="btn {{ $loop->first ? 'btn-primary' : 'btn-secondary' }}">{{ __('errors.actions.home') }}</a>
                            @break
                        @case('back')
                            {{-- No session here (url()->previous() needs one): the browser history, with the home page as fallback. --}}
                            <a href="{{ $homeUrl }}" class="btn {{ $loop->first ? 'btn-primary' : 'btn-secondary' }}" onclick="if (window.history.length > 1) { window.history.back(); return false; }">{{ __('errors.actions.back') }}</a>
                            @break
                        @case('search')
                            @if ($searchUrl !== null)
                                <a href="{{ $searchUrl }}" class="btn {{ $loop->first ? 'btn-primary' : 'btn-secondary' }}">{{ __('errors.actions.search') }}</a>
                            @endif
                            @break
                        @case('reload')
                            <a href="" class="btn {{ $loop->first ? 'btn-primary' : 'btn-secondary' }}" onclick="window.location.reload(); return false;">{{ __('errors.actions.reload') }}</a>
                            @break
                    @endswitch
                @endforeach
            </div>
        </section>
    </main>

    <footer>
        <div class="footer-inner">{{ __('ui.footer.copyright', ['year' => date('Y')]) }}</div>
    </footer>
</body>
</html>
