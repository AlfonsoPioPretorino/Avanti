@props(['accent' => null, 'reason' => null, 'preferencesUrl' => null, 'preferencesText' => null, 'preferencesLink' => null])
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ config('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
@if (filled($reason))
{{ $reason }}

@endif
@if (filled($preferencesUrl))
{{ $preferencesText ?? __('notifications.footer.preferences') }} {{ $preferencesLink ?? __('notifications.footer.preferences_link') }}: {{ $preferencesUrl }}

@endif
{{ __('notifications.footer.signature', ['year' => date('Y'), 'app' => config('app.name')]) }}
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
