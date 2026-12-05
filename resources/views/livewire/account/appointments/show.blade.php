@php
    use App\Support\DateFormat;
    use App\Support\Money;
    use App\Support\Phone;

    $tz = $shop->timezone;
    $status = $appointment->status;
    $badge = $status->isCancelled() ? 'cancelled' : $status->value;
    $isPending = $status === \App\Enums\AppointmentStatus::Pending;
    $phone = $shop->phone ? (Phone::formatInternational($shop->phone) ?? $shop->phone) : null;
@endphp

<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div class="flex flex-col gap-2">
        <a href="{{ route('account.appointments.index') }}" class="text-sm font-medium text-brand-700 hover:underline"><span aria-hidden="true">←</span> {{ __('appointments.show.back') }}</a>
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">{{ $appointment->service_name }}</h1>
            <x-ui.badge :status="$badge">{{ $status->label() }}</x-ui.badge>
        </div>
    </div>

    @if ($notice)
        <div role="status" class="rounded-xl border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-ink">{{ $notice }}</div>
    @endif

    <x-ui.card>
        <dl class="grid gap-3 text-sm sm:grid-cols-[10rem_1fr]">
            <dt class="text-stone-600">{{ __('appointments.fields.shop') }}</dt>
            <dd class="font-semibold">
                @if (\Illuminate\Support\Facades\Route::has('shops.show') && ! $shop->trashed())
                    <a href="{{ route('shops.show', ['shop' => $shop]) }}" class="text-brand-700 hover:underline">{{ $shop->name }}</a>
                @else
                    {{ $shop->name }}
                @endif
            </dd>
            @php($address = \App\Domain\CustomerBooking\AppointmentIcs::streetAddress($shop))
            @if ($address)
                <dt class="text-stone-600">{{ __('appointments.fields.address') }}</dt>
                <dd>{{ $address }}</dd>
            @endif
            @if ($phone)
                <dt class="text-stone-600">{{ __('appointments.fields.phone') }}</dt>
                <dd><a href="tel:{{ $shop->phone }}" class="text-brand-700 hover:underline">{{ $phone }}</a></dd>
            @endif
            <dt class="text-stone-600">{{ __('appointments.fields.service') }}</dt>
            <dd>{{ $appointment->service_name }}</dd>
            <dt class="text-stone-600">{{ __('appointments.fields.staff') }}</dt>
            <dd>{{ $appointment->member?->display_name }}</dd>
            <dt class="text-stone-600">{{ __('appointments.fields.when') }}</dt>
            <dd><span class="inline-block first-letter:uppercase">{{ DateFormat::longDate($appointment->starts_at, $tz) }}</span>, {{ __('booking_flow.review.at', ['time' => DateFormat::time($appointment->starts_at, $tz)]) }}</dd>
            <dt class="text-stone-600">{{ __('appointments.fields.duration') }}</dt>
            <dd>{{ __('booking_flow.duration', ['minutes' => $appointment->duration_minutes]) }}</dd>
            <dt class="text-stone-600">{{ __('appointments.fields.price') }}</dt>
            <dd class="whitespace-nowrap">{{ $appointment->price_cents === null ? __('booking_flow.price_on_request') : Money::format($appointment->price_cents) }}</dd>
            @if ($appointment->customer_note)
                <dt class="text-stone-600">{{ __('appointments.fields.note') }}</dt>
                <dd class="whitespace-pre-line">{{ $appointment->customer_note }}</dd>
            @endif
            @if ($status->isCancelled() && $appointment->cancellation_reason)
                <dt class="text-stone-600">{{ __('appointments.fields.cancellation_reason') }}</dt>
                <dd>{{ $appointment->cancellation_reason }}</dd>
            @endif
        </dl>
    </x-ui.card>

    <div class="flex flex-col gap-3">
        <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
            @if ($rateLabel)
                <x-ui.button :href="route('ratings.create', $shop)" data-test="rate-appointment">{{ $rateLabel }}</x-ui.button>
            @endif
            @unless ($status->isCancelled())
                <x-ui.button :href="route('account.appointments.ics', $appointment)" variant="secondary">{{ __('appointments.actions.add_to_calendar') }}</x-ui.button>
            @endunless
            @if ($canChange && $canReschedule && ! $rescheduling)
                <x-ui.button variant="secondary" wire:click="startReschedule">{{ __('appointments.actions.reschedule') }}</x-ui.button>
            @endif
            @if ($canCancel)
                <x-ui.button variant="danger" x-on:click="$dispatch('open-modal', 'cancel-appointment')" data-test="cancel-appointment">
                    {{ $isPending ? __('appointments.actions.cancel_request') : __('appointments.actions.cancel') }}
                </x-ui.button>
            @endif
        </div>

        @if ($isPending && $canCancel && ! $canChange)
            <p class="text-sm text-stone-600">{{ __('appointments.show.pending_cancel_until_start') }}</p>
        @endif

        @if ($status->isActive() && ! $canChange && ! $canCancel)
            <p class="rounded-xl bg-white px-4 py-3 text-sm ring-1 ring-stone-200">
                {{ __('appointments.show.contact_shop') }}
                @if ($phone)
                    <a href="tel:{{ $shop->phone }}" class="font-semibold text-brand-700 hover:underline">{{ $phone }}</a>
                @endif
            </p>
        @elseif ($canChange)
            <p class="text-sm text-stone-600">
                {{ __('appointments.show.change_until', ['date' => DateFormat::dateTime($appointment->starts_at->subHours($shop->booking_settings->cancellationNoticeHours), $tz)]) }}
            </p>
        @endif

        @foreach (['cancel', 'reschedule'] as $errorKey)
            @error($errorKey)
                <div role="alert" class="rounded-xl border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-ink">{{ $message }}</div>
            @enderror
        @endforeach
    </div>

    @if ($rescheduling && $picker !== null)
        <x-ui.card>
            <x-slot:header>{{ __('appointments.reschedule.title') }}</x-slot:header>
            <div class="flex flex-col gap-5">
                @if ($members->count() > 0)
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-medium">{{ __('appointments.reschedule.with') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button size="sm" :variant="$rescheduleMemberId === null ? 'primary' : 'secondary'" wire:click="chooseRescheduleMember('anyone')"
                                         aria-pressed="{{ $rescheduleMemberId === null ? 'true' : 'false' }}">{{ __('booking_flow.staff.anyone') }}</x-ui.button>
                            @foreach ($members as $option)
                                <x-ui.button size="sm" wire:key="reschedule-member-{{ $option->id }}" :variant="$rescheduleMemberId === $option->id ? 'primary' : 'secondary'"
                                             wire:click="chooseRescheduleMember({{ $option->id }})"
                                             aria-pressed="{{ $rescheduleMemberId === $option->id ? 'true' : 'false' }}">{{ $option->display_name }}</x-ui.button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                @include('livewire.booking.partials.day-slot-picker', [
                    'picker' => $picker,
                    'selectedDate' => $date,
                    'selectedSlot' => $newSlotKey,
                    'slotAction' => 'pickNewSlot',
                    'timezone' => $tz,
                ])

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <x-ui.button variant="ghost" wire:click="stopReschedule">{{ __('appointments.reschedule.keep') }}</x-ui.button>
                    @if ($newSlot)
                        <x-ui.button wire:click="confirmReschedule" wire:loading.attr="disabled" wire:target="confirmReschedule">
                            {{ __('appointments.reschedule.confirm', ['when' => DateFormat::weekdayDayMonth($newSlot->startsAt, $tz), 'time' => $newSlot->label]) }}
                        </x-ui.button>
                    @endif
                </div>
            </div>
        </x-ui.card>
    @endif

    @if ($canCancel)
        <x-ui.modal name="cancel-appointment" :title="$isPending ? __('appointments.cancel.title_request') : __('appointments.cancel.title')">
            <form wire:submit="cancel" class="flex flex-col gap-4">
                <p class="text-sm text-stone-700">{{ __($isPending ? 'appointments.cancel.text_request' : 'appointments.cancel.text', ['when' => DateFormat::dateTime($appointment->starts_at, $tz)]) }}</p>
                <div class="flex flex-col gap-1.5">
                    <label for="cancel-reason" class="text-sm font-medium">{{ __('appointments.cancel.reason') }} <span class="font-normal text-stone-600">({{ __('booking_flow.review.optional') }})</span></label>
                    <textarea id="cancel-reason" wire:model="cancelReason"
                              @error('cancelReason') aria-invalid="true" aria-describedby="cancel-reason-error" @enderror rows="2" maxlength="{{ \App\Livewire\Account\Appointments\AppointmentShow::REASON_MAX }}"
                              class="block w-full rounded-xl border border-stone-500 px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                    @error('cancelReason') <p id="cancel-reason-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-ui.button variant="ghost" x-on:click="$dispatch('close-modal', 'cancel-appointment')">{{ __('appointments.cancel.keep') }}</x-ui.button>
                    <x-ui.button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="cancel">{{ __('appointments.cancel.confirm') }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
