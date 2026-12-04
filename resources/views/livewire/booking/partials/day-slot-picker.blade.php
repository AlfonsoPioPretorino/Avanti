{{--
    Day strip + slots of the selected day (PicksDayAndSlot). Params: $picker (days, slots, hasPrevious, hasNext),
    $selectedDate (Y-m-d|null), $selectedSlot (key|null), $slotAction (Livewire method receiving the slot key).
--}}
@php
    $selectedDay = collect($picker['days'])->firstWhere('date', $selectedDate);
    $anyAvailable = collect($picker['days'])->contains(fn ($day) => $day->available);
    // "Prova un altro giorno": the next day with free slots in the strip already computed (no extra queries).
    $nextAvailableDay = collect($picker['days'])->first(fn ($day) => $day->available && $day->date > $selectedDate);
@endphp

<div class="flex flex-col gap-5">
    <section aria-labelledby="picker-days-title" class="flex flex-col gap-3">
        <div class="flex items-center justify-between gap-2">
            <h3 id="picker-days-title" class="font-semibold">{{ __('booking_flow.picker.choose_day') }}</h3>
            <div class="flex gap-1">
                <x-ui.button variant="secondary" size="sm" class="min-w-11 sm:min-w-9" wire:click="previousDays" :disabled="! $picker['hasPrevious']"
                             aria-label="{{ __('booking_flow.picker.previous_days') }}">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6" /></svg>
                </x-ui.button>
                <x-ui.button variant="secondary" size="sm" class="min-w-11 sm:min-w-9" wire:click="nextDays" :disabled="! $picker['hasNext']"
                             aria-label="{{ __('booking_flow.picker.next_days') }}">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6" /></svg>
                </x-ui.button>
            </div>
        </div>

        <ul class="-mx-1 flex snap-x gap-2 overflow-x-auto px-1 pb-2" role="list">
            @foreach ($picker['days'] as $day)
                @php($isSelected = $day->date === $selectedDate)
                <li wire:key="day-{{ $day->date }}" class="snap-start">
                    <button type="button" wire:click="selectDay('{{ $day->date }}')"
                            aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                            aria-label="{{ $day->longDate }}{{ $day->available ? '' : ' – '.__('booking_flow.picker.day_full') }}"
                            @class([
                                'flex w-16 flex-col items-center rounded-xl px-2 py-2 text-sm ring-1 ring-inset transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700',
                                'bg-accent text-white ring-transparent' => $isSelected,
                                'bg-white text-ink ring-stone-300 hover:bg-stone-50' => ! $isSelected && $day->available,
                                'bg-stone-100 text-stone-600 ring-stone-200' => ! $isSelected && ! $day->available,
                            ])>
                        <span class="text-xs uppercase">{{ $day->weekday }}</span>
                        <span class="font-semibold">{{ $day->dayMonth }}</span>
                        @unless ($day->available)
                            <span class="text-[0.65rem]" aria-hidden="true">{{ __('booking_flow.picker.day_full_short') }}</span>
                        @endunless
                    </button>
                </li>
            @endforeach
        </ul>

        @unless ($anyAvailable)
            <p class="text-sm text-stone-600">{{ __('booking_flow.picker.no_days') }}</p>
        @endunless
    </section>

    @if ($selectedDate !== null)
        <section aria-labelledby="picker-slots-title" class="flex flex-col gap-3">
            <h3 id="picker-slots-title" class="font-semibold first-letter:uppercase">
                {{ $selectedDay?->longDate ?? \App\Support\DateFormat::longDate(\App\Domain\Hours\LocalDateTime::toUtc($selectedDate, '12:00', $timezone), $timezone) }}
            </h3>

            @if ($picker['slots'] === [])
                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-stone-200">
                    <x-ui.empty-state icon="clock" :title="__('booking_flow.picker.no_slots_title')" compact class="px-5 py-6">
                        {{ __('booking_flow.picker.no_slots') }}
                        @if ($nextAvailableDay || $picker['hasNext'])
                            <x-slot:action>
                                @if ($nextAvailableDay)
                                    <x-ui.button variant="secondary" wire:click="selectDay('{{ $nextAvailableDay->date }}')" data-next-available-day="{{ $nextAvailableDay->date }}">
                                        {{ __('booking_flow.picker.try_day', ['day' => $nextAvailableDay->longDate]) }}
                                    </x-ui.button>
                                @else
                                    <x-ui.button variant="secondary" wire:click="nextDays">{{ __('booking_flow.picker.try_next_days') }}</x-ui.button>
                                @endif
                            </x-slot:action>
                        @endif
                    </x-ui.empty-state>
                </div>
            @else
                <ul class="grid grid-cols-3 gap-2 sm:grid-cols-5 md:grid-cols-6" role="list">
                    @foreach ($picker['slots'] as $option)
                        @php($isChosen = $option->key === $selectedSlot)
                        <li wire:key="slot-{{ $option->key }}">
                            <button type="button" wire:click="{{ $slotAction }}('{{ $option->key }}')"
                                    aria-label="{{ $option->ariaLabel }}" aria-pressed="{{ $isChosen ? 'true' : 'false' }}"
                                    @class([
                                        'min-h-11 w-full rounded-xl px-2 py-2.5 text-sm font-semibold ring-1 ring-inset transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 data-loading:opacity-75',
                                        'bg-accent text-white ring-transparent' => $isChosen,
                                        'bg-white text-ink ring-stone-300 hover:bg-brand-50' => ! $isChosen,
                                    ])>
                                {{ $option->label }}
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</div>
