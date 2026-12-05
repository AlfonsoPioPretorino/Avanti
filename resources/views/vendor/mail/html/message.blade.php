{{--
    Avanti mail layout (docs/06-UI-GUIDELINES.md): logo on cream, white card, Italian footer.
    Props (all optional: framework mails such as password reset use the defaults):
    - accent: "#RRGGBB" stripe above the card (a shop's contrast-safe accent, see AccentColor::effective());
    - reason: why the recipient gets this email;
    - preferencesUrl: link to the notification preferences (customer reminders, rating e-mails);
    - preferencesText / preferencesLink: footer sentence and link text for it (default: the reminders wording).
--}}
@props(['accent' => null, 'reason' => null, 'preferencesUrl' => null, 'preferencesText' => null, 'preferencesLink' => null])
<x-mail::layout :accent="$accent">
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
@if (filled($reason))
{{ \App\Support\MailText::inline($reason) }}

@endif
@if (filled($preferencesUrl))
{{ $preferencesText ?? __('notifications.footer.preferences') }} [{{ $preferencesLink ?? __('notifications.footer.preferences_link') }}]({{ $preferencesUrl }})

@endif
{{ __('notifications.footer.signature', ['year' => date('Y'), 'app' => config('app.name')]) }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
