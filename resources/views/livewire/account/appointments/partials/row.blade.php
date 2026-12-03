{{-- One appointment in "I miei appuntamenti". Param: $appointment (with shop, member). --}}
@php
    $tz = $appointment->shop->timezone ?? \App\Support\DateFormat::DEFAULT_TIMEZONE;
    $badge = match (true) {
        $appointment->status->isCancelled() => 'cancelled',
        default => $appointment->status->value,
    };
@endphp

<li wire:key="appointment-{{ $appointment->ulid }}">
    <a href="{{ route('account.appointments.show', $appointment) }}"
       class="flex flex-col gap-1 rounded-2xl bg-white px-4 py-3 shadow-sm ring-1 ring-stone-200 transition hover:ring-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 sm:flex-row sm:items-center sm:justify-between">
        <span class="flex flex-col">
            <span class="font-semibold first-letter:uppercase">
                {{ \App\Support\DateFormat::weekdayShort($appointment->starts_at, $tz) }} {{ \App\Support\DateFormat::date($appointment->starts_at, $tz) }}
                · {{ \App\Support\DateFormat::time($appointment->starts_at, $tz) }}
            </span>
            <span class="text-sm text-stone-700">{{ $appointment->service_name }} · {{ $appointment->shop?->name ?? __('appointments.shop_unavailable') }}</span>
        </span>
        <x-ui.badge :status="$badge" class="self-start sm:self-center">{{ $appointment->status->label() }}</x-ui.badge>
    </a>
</li>
