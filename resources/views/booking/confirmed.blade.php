@php
    use App\Enums\AppointmentStatus;
    use App\Support\DateFormat;
    use App\Support\Money;

    $tz = $shop->timezone;
    $pending = $appointment->status === AppointmentStatus::Pending;
@endphp

<x-layouts.public :title="__('booking_flow.done.title')">
    <div class="mx-auto flex max-w-xl flex-col gap-6">
        <div role="status" class="flex flex-col gap-2">
            <h1 class="text-2xl font-semibold tracking-tight">
                {{ $pending ? __('booking_flow.done.pending_heading') : __('booking_flow.done.confirmed_heading') }}
            </h1>
            <p class="text-stone-700">
                {{ $pending
                    ? __('booking_flow.done.pending_text', ['shop' => $shop->name])
                    : __('booking_flow.done.confirmed_text', ['when' => DateFormat::weekdayDayMonth($appointment->starts_at, $tz), 'time' => DateFormat::time($appointment->starts_at, $tz)]) }}
            </p>
        </div>

        <x-ui.card>
            <dl class="grid gap-3 text-sm sm:grid-cols-[10rem_1fr]">
                <dt class="text-stone-600">{{ __('appointments.fields.shop') }}</dt>
                <dd class="font-semibold">{{ $shop->name }}</dd>
                <dt class="text-stone-600">{{ __('appointments.fields.service') }}</dt>
                <dd>{{ $appointment->service_name }}</dd>
                <dt class="text-stone-600">{{ __('appointments.fields.staff') }}</dt>
                <dd>{{ $appointment->member?->display_name }}</dd>
                <dt class="text-stone-600">{{ __('appointments.fields.when') }}</dt>
                <dd><span class="inline-block first-letter:uppercase">{{ DateFormat::longDate($appointment->starts_at, $tz) }}</span>, {{ __('booking_flow.review.at', ['time' => DateFormat::time($appointment->starts_at, $tz)]) }}</dd>
                <dt class="text-stone-600">{{ __('appointments.fields.status') }}</dt>
                <dd><x-ui.badge :status="$pending ? 'pending' : 'confirmed'">{{ $appointment->status->label() }}</x-ui.badge></dd>
                <dt class="text-stone-600">{{ __('appointments.fields.price') }}</dt>
                <dd class="whitespace-nowrap">{{ $appointment->price_cents === null ? __('booking_flow.price_on_request') : Money::format($appointment->price_cents) }}</dd>
            </dl>
        </x-ui.card>

        <div class="flex flex-col gap-2 sm:flex-row">
            <x-ui.button :href="route('account.appointments.ics', $appointment)" variant="secondary">{{ __('appointments.actions.add_to_calendar') }}</x-ui.button>
            <x-ui.button :href="route('account.appointments.index')">{{ __('appointments.actions.my_appointments') }}</x-ui.button>
        </div>
    </div>
</x-layouts.public>
