@php
    $pageTitle = trim((string) ($title ?? ''));
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ $themeColor ?? '#FBF5EE' }}">

<title>{{ $pageTitle !== '' ? $pageTitle.__('ui.title_suffix') : __('ui.app_name') }}</title>

<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- Explicit (not auto-injected) so Alpine is available on pages without Livewire components. --}}
@livewireStyles
