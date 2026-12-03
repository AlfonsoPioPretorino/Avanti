{{-- One appointment in the customer history. Expects $appointment (App\Models\Appointment) and $timezone. --}}
<li class="flex flex-col gap-1 px-5 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-6">
    <div class="min-w-0">
        <p class="font-medium text-ink">
            <time datetime="{{ $appointment->starts_at->toIso8601String() }}">
                {{ \App\Support\DateFormat::dateTime($appointment->starts_at, $timezone) }}
            </time>
            · {{ $appointment->service_name }}
        </p>
        @if ($appointment->member)
            <p class="text-sm text-stone-600">{{ __('customers.history.with', ['name' => $appointment->member->display_name]) }}</p>
        @endif
    </div>
    <div class="flex shrink-0 items-center gap-3">
        <span class="text-sm whitespace-nowrap text-stone-700 tabular-nums">
            {{ $appointment->price_cents === null ? __('customers.history.price_on_request') : \App\Support\Money::format($appointment->price_cents) }}
        </span>
        <x-ui.badge :status="$appointment->status->isCancelled() ? 'cancelled' : $appointment->status->value">{{ $appointment->status->label() }}</x-ui.badge>
    </div>
</li>
