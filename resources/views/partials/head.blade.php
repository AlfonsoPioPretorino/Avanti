{{--
    <head> content shared by every layout. SEO: $description, $canonical, $ogImage (absolute URLs),
    $ogType and $robots are optional; public pages get sensible defaults (App\Support\Seo).
--}}
@php
    $pageTitle = trim((string) ($title ?? ''));
    $fullTitle = $pageTitle !== '' ? $pageTitle.__('ui.title_suffix') : __('ui.app_name');
    $metaDescription = \App\Support\Seo::description($description ?? null);
    $canonicalUrl = $canonical ?? \App\Support\Seo::canonical();
    $ogImageUrl = $ogImage ?? \App\Support\Seo::defaultImage();
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ $themeColor ?? '#FBF5EE' }}">

<title>{{ $fullTitle }}</title>
<meta name="description" content="{{ $metaDescription }}">
@if (! empty($robots))
    <meta name="robots" content="{{ $robots }}">
@endif
<link rel="canonical" href="{{ $canonicalUrl }}">

<meta property="og:site_name" content="{{ __('ui.app_name') }}">
<meta property="og:locale" content="it_IT">
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
<meta property="og:title" content="{{ $pageTitle !== '' ? $pageTitle : __('ui.app_name') }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta property="og:url" content="{{ $canonicalUrl }}">
<meta property="og:image" content="{{ $ogImageUrl }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $pageTitle !== '' ? $pageTitle : __('ui.app_name') }}">
<meta name="twitter:description" content="{{ $metaDescription }}">
<meta name="twitter:image" content="{{ $ogImageUrl }}">

<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- Explicit (not auto-injected) so Alpine is available on pages without Livewire components. --}}
@livewireStyles
@stack('head')
