{{--
    Body of every Avanti notification e-mail (App\Notifications\Mail\BrandedMail). Same data as Laravel's
    notifications::email plus: $details (label => value rows shown in a panel), $accent, $reason,
    $preferencesUrl, $preferencesText, $preferencesLink (footer, see vendor/mail/html/message.blade.php).
--}}
<x-mail::message :accent="$accent ?? null" :reason="$reason ?? null" :preferences-url="$preferencesUrl ?? null" :preferences-text="$preferencesText ?? null" :preferences-link="$preferencesLink ?? null">
@if (! empty($greeting))
# {{ \App\Support\MailText::inline($greeting) }}
@endif

@foreach ($introLines as $line)
{{ \App\Support\MailText::inline($line) }}

@endforeach
@if (! empty($details))
<x-mail::panel>
@foreach ($details as $label => $value)
**{{ \App\Support\MailText::inline($label) }}:** {{ \App\Support\MailText::inline($value) }}<br>
@endforeach
</x-mail::panel>
@endif

@isset($actionText)
<x-mail::button :url="$actionUrl" color="primary">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
{{ \App\Support\MailText::inline($line) }}

@endforeach
@if (! empty($salutation))
{{ \App\Support\MailText::inline($salutation) }}
@endif

@isset($actionText)
<x-slot:subcopy>
{{ __('notifications.subcopy', ['action' => $actionText]) }} <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
