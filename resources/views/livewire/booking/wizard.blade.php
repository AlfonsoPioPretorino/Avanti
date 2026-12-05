@php
    use App\Support\DateFormat;
    use App\Support\Money;

    $steps = ['service', 'staff', 'slot', 'review'];
    $currentIndex = array_search($step, $steps, true);
    $tz = $shop->timezone;
    $price = fn ($cents) => $cents === null ? __('booking_flow.price_on_request') : Money::format($cents);
@endphp

{{-- booking-step-changed (BookingWizard::rendered): focus the new step heading and announce the step. --}}
{{-- Browser history: every step change pushes an entry, so the browser "Back" button goes to the previous
     step instead of leaving the wizard (popstate → goTo, which only ever moves backwards). --}}
<div class="mx-auto flex max-w-3xl flex-col gap-6"
     x-data="{
        announcement: '',
        restoring: null,
        init() {
            history.replaceState({ ...(history.state ?? {}), bookingStep: $wire.step }, '');
        },
        stepChanged(detail) {
            this.announcement = detail.announcement ?? '';
            if (this.restoring === detail.step) {
                this.restoring = null;
            } else if (history.state?.bookingStep !== detail.step) {
                history.pushState({ bookingStep: detail.step }, '');
            }
            this.$nextTick(() => requestAnimationFrame(() => document.getElementById('step-title')?.focus()));
        },
        popped(state) {
            const target = state?.bookingStep;
            if (! target || target === $wire.step) return;
            this.restoring = target;
            $wire.goTo(target).then(() => {
                // A forward step cannot be restored (it needs a new choice): keep the entry on the real step.
                if ($wire.step !== target) {
                    this.restoring = null;
                    history.replaceState({ bookingStep: $wire.step }, '');
                }
            });
        },
     }"
     x-on:booking-step-changed.window="stepChanged($event.detail)"
     x-on:popstate.window="popped($event.state)">
    <p class="sr-only" aria-live="polite" aria-atomic="true" wire:ignore x-text="announcement"></p>

    <header class="flex flex-col gap-1">
        <p class="text-sm font-medium text-stone-600">
            @if (\Illuminate\Support\Facades\Route::has('shops.show'))
                <a href="{{ route('shops.show', ['shop' => $shop]) }}" class="text-brand-700 hover:underline">{{ $shop->name }}</a>
            @else
                {{ $shop->name }}
            @endif
        </p>
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('booking_flow.heading') }}</h1>
    </header>

    <nav aria-label="{{ __('booking_flow.steps.label') }}">
        <ol class="grid grid-cols-4 gap-2 text-xs sm:text-sm">
            @foreach ($steps as $i => $name)
                <li @if ($i === $currentIndex) aria-current="step" @endif
                    @class([
                        'flex flex-col gap-1 border-t-4 pt-2',
                        'border-brand-700 font-semibold text-ink' => $i <= $currentIndex,
                        'border-stone-200 text-stone-600' => $i > $currentIndex,
                    ])>
                    <span class="sr-only">{{ __('booking_flow.steps.position', ['n' => $i + 1, 'total' => count($steps)]) }}</span>
                    @if ($i < $currentIndex)
                        <button type="button" wire:click="goTo('{{ $name }}')" class="-my-2 min-h-11 py-2 text-left hover:underline focus-visible:outline-2 focus-visible:outline-brand-700">{{ __('booking_flow.steps.'.$name) }}</button>
                    @else
                        <span>{{ __('booking_flow.steps.'.$name) }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>

    @if ($notice)
        <div role="status" class="rounded-xl border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-ink">{{ $notice }}</div>
    @endif

    {{-- Summary of what is already chosen --}}
    @if ($service && $step !== 'service' && $step !== 'review')
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-white px-4 py-3 text-sm shadow-sm ring-1 ring-stone-200">
            <p>
                <span class="font-semibold">{{ $service->name }}</span>
                <span class="text-stone-600">· {{ __('booking_flow.duration', ['minutes' => $service->duration_minutes]) }} · <span class="whitespace-nowrap">{{ $price($service->price_cents) }}</span></span>
                @if ($step === 'slot')
                    <span class="text-stone-600">· {{ $member?->display_name ?? __('booking_flow.staff.anyone') }}</span>
                @endif
            </p>
            <button type="button" wire:click="goTo('{{ $step === 'slot' ? 'staff' : 'service' }}')" class="-my-2 -mr-2 inline-flex min-h-11 items-center px-2 font-semibold text-brand-700 hover:underline">{{ __('booking_flow.change') }}</button>
        </div>
    @endif

    @switch ($step)
        @case('service')
            <section aria-labelledby="step-title" class="flex flex-col gap-4">
                <h2 id="step-title" tabindex="-1" class="text-lg font-semibold outline-none">{{ __('booking_flow.service.title') }}</h2>
                @forelse ($groups as $group)
                    <div class="flex flex-col gap-2">
                        @if (count($groups) > 1)
                            <h3 class="text-sm font-semibold tracking-wide text-stone-600 uppercase">{{ $group['name'] ?? __('booking_flow.service.other') }}</h3>
                        @endif
                        <ul class="flex flex-col gap-2" role="list">
                            @foreach ($group['services'] as $option)
                                <li wire:key="service-{{ $option->id }}">
                                    <button type="button" wire:click="chooseService({{ $option->id }})"
                                            class="flex w-full items-start justify-between gap-4 rounded-2xl bg-white px-4 py-3 text-left shadow-sm ring-1 ring-stone-200 transition hover:ring-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                                        <span class="flex flex-col gap-0.5">
                                            <span class="font-semibold">{{ $option->name }}</span>
                                            @if ($option->description)
                                                <span class="line-clamp-2 text-sm text-stone-600">{{ $option->description }}</span>
                                            @endif
                                            <span class="text-sm text-stone-600">{{ __('booking_flow.duration', ['minutes' => $option->duration_minutes]) }}</span>
                                        </span>
                                        <span class="font-semibold whitespace-nowrap">{{ $price($option->price_cents) }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <x-ui.card>
                        <x-ui.empty-state icon="list" :title="__('booking_flow.service.none_title')" compact>
                            {{ __('booking_flow.service.none') }}
                            @if (\Illuminate\Support\Facades\Route::has('shops.show'))
                                <x-slot:action>
                                    <x-ui.button variant="secondary" :href="route('shops.show', ['shop' => $shop])">{{ __('booking_flow.service.none_action') }}</x-ui.button>
                                </x-slot:action>
                            @endif
                        </x-ui.empty-state>
                    </x-ui.card>
                @endforelse
            </section>
            @break

        @case('staff')
            <section aria-labelledby="step-title" class="flex flex-col gap-4">
                <h2 id="step-title" tabindex="-1" class="text-lg font-semibold outline-none">{{ __('booking_flow.staff.title') }}</h2>
                @if ($members->isEmpty())
                    <x-ui.card>
                        <x-ui.empty-state icon="users" :title="__('booking_flow.staff.none_title')" compact>
                            {{ __('booking_flow.staff.none') }}
                            <x-slot:action>
                                <x-ui.button variant="secondary" wire:click="goTo('service')">{{ __('booking_flow.staff.none_action') }}</x-ui.button>
                            </x-slot:action>
                        </x-ui.empty-state>
                    </x-ui.card>
                @else
                    <ul class="grid gap-2 sm:grid-cols-2" role="list">
                        <li>
                            <button type="button" wire:click="chooseMember('anyone')"
                                    class="flex w-full flex-col rounded-2xl bg-white px-4 py-3 text-left shadow-sm ring-1 ring-stone-200 transition hover:ring-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                                <span class="font-semibold">{{ __('booking_flow.staff.anyone') }}</span>
                                <span class="text-sm text-stone-600">{{ __('booking_flow.staff.anyone_hint') }}</span>
                            </button>
                        </li>
                        @foreach ($members as $option)
                            <li wire:key="member-{{ $option->id }}">
                                <button type="button" wire:click="chooseMember({{ $option->id }})"
                                        class="flex w-full items-center gap-3 rounded-2xl bg-white px-4 py-3 text-left shadow-sm ring-1 ring-stone-200 transition hover:ring-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700">
                                    <x-ui.avatar :member="$option" tone="brand" decorative />
                                    <span class="font-semibold">{{ $option->display_name }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div>
                    <x-ui.button variant="ghost" wire:click="goTo('service')" data-test="wizard-back">
                        <span aria-hidden="true">←</span> {{ __('booking_flow.nav.back_to_service') }}
                    </x-ui.button>
                </div>
            </section>
            @break

        @case('slot')
            <section aria-labelledby="step-title" class="flex flex-col gap-4">
                <h2 id="step-title" tabindex="-1" class="text-lg font-semibold outline-none">{{ __('booking_flow.slot.title') }}</h2>
                @include('livewire.booking.partials.day-slot-picker', [
                    'picker' => $picker,
                    'selectedDate' => $date,
                    'selectedSlot' => $slotKey,
                    'slotAction' => 'chooseSlot',
                    'timezone' => $tz,
                ])
                <div>
                    <x-ui.button variant="ghost" wire:click="goTo('staff')" data-test="wizard-back">
                        <span aria-hidden="true">←</span> {{ __('booking_flow.nav.back_to_staff') }}
                    </x-ui.button>
                </div>
            </section>
            @break

        @case('review')
            <section aria-labelledby="step-title" class="flex flex-col gap-4">
                <h2 id="step-title" tabindex="-1" class="text-lg font-semibold outline-none">{{ __('booking_flow.review.title') }}</h2>

                @if ($chosenSlot && $service)
                    <x-ui.card>
                        <dl class="grid gap-3 text-sm sm:grid-cols-[10rem_1fr]">
                            <dt class="text-stone-600">{{ __('booking_flow.review.service') }}</dt>
                            <dd class="font-semibold">{{ $service->name }}</dd>
                            <dt class="text-stone-600">{{ __('booking_flow.review.staff') }}</dt>
                            <dd>{{ $member?->display_name ?? __('booking_flow.staff.anyone') }}</dd>
                            <dt class="text-stone-600">{{ __('booking_flow.review.when') }}</dt>
                            <dd><span class="inline-block first-letter:uppercase">{{ DateFormat::longDate($chosenSlot->startsAt, $tz) }}</span>, {{ __('booking_flow.review.at', ['time' => $chosenSlot->label]) }}</dd>
                            <dt class="text-stone-600">{{ __('booking_flow.review.duration') }}</dt>
                            <dd>{{ __('booking_flow.duration', ['minutes' => $service->duration_minutes]) }}</dd>
                            <dt class="text-stone-600">{{ __('booking_flow.review.price') }}</dt>
                            <dd class="whitespace-nowrap">{{ $price($service->price_cents) }}</dd>
                        </dl>
                    </x-ui.card>

                    <p class="text-sm text-stone-600">
                        {{ $noticeHours > 0 ? trans_choice('booking_flow.review.policy', $noticeHours, ['hours' => $noticeHours]) : __('booking_flow.review.policy_none') }}
                    </p>

                    <form wire:submit="confirm" class="flex flex-col gap-4">
                        <div class="flex flex-col gap-1.5" x-data="{ length: $wire.note.length }">
                            <label for="booking-note" class="text-sm font-medium text-ink">{{ __('booking_flow.review.note') }} <span class="font-normal text-stone-600">({{ __('booking_flow.review.optional') }})</span></label>
                            @if ($isHealth)
                                <p id="booking-health-warning" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('booking_flow.review.health_warning') }}</p>
                            @endif
                            <textarea id="booking-note" wire:model="note" rows="3" maxlength="{{ \App\Livewire\Booking\BookingWizard::NOTE_MAX }}"
                                      x-on:input="length = $event.target.value.length"
                                      aria-describedby="booking-note-count{{ $isHealth ? ' booking-health-warning' : '' }}{{ $errors->has('note') ? ' booking-note-error' : '' }}"
                                      @error('note') aria-invalid="true" @enderror
                                      placeholder="{{ __('booking_flow.review.note_placeholder') }}"
                                      class="block w-full rounded-xl border border-stone-500 px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                            <p id="booking-note-count" class="text-right text-xs text-stone-600"><span x-text="length">{{ mb_strlen($note) }}</span>/{{ \App\Livewire\Booking\BookingWizard::NOTE_MAX }}</p>
                            @error('note') <p id="booking-note-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                        </div>

                        @error('confirm')
                            <div role="alert" class="rounded-xl border-l-4 border-red-600 bg-red-50 px-4 py-3 text-sm text-ink">{{ $message }}</div>
                        @enderror

                        @if ($isGuest)
                            <p class="text-sm text-stone-600">{{ __('booking_flow.review.guest_hint') }}</p>
                        @endif

                        {{-- Sticky on phones so "Conferma" is always within thumb reach (safe-area aware). --}}
                        <div data-feedback-avoid class="sticky bottom-0 z-10 -mx-4 flex flex-col-reverse gap-2 border-t border-stone-200 bg-cream/95 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur-sm sm:static sm:mx-0 sm:flex-row sm:justify-between sm:border-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none">
                            <x-ui.button variant="ghost" wire:click="goTo('slot')" data-test="wizard-back"><span aria-hidden="true">←</span> {{ __('booking_flow.review.back') }}</x-ui.button>
                            <x-ui.button type="submit" size="lg" wire:loading.attr="disabled" wire:target="confirm">{{ __('booking_flow.review.confirm') }}</x-ui.button>
                        </div>
                    </form>
                @endif
            </section>
            @break
    @endswitch
</div>
