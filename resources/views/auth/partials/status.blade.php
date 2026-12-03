{{-- Flash status from Fortify (`session('status')`): known codes are mapped to Italian copy, other values are already translated. --}}
@php
    $status = session('status');
    $message = match ($status) {
        null => null,
        'verification-link-sent' => __('auth.verify.sent'),
        'profile-information-updated' => __('account.profile.saved'),
        'password-updated' => __('account.password.saved'),
        default => $status,
    };
@endphp

@if ($message)
    <div role="status" class="rounded-xl border-l-4 border-emerald-600 bg-emerald-50 px-4 py-3 text-sm text-ink">
        {{ $message }}
    </div>
@endif
