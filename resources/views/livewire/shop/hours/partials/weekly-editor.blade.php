{{--
    Weekly hours editor shared by opening hours and staff working hours
    (state and actions: App\Livewire\Shop\Hours\Concerns\EditsWeeklySchedule).
    Variables: $days (component state), $readOnly (bool), $emptyLabel (e.g. "Chiuso").
--}}
@php($emptyLabel ??= __('hours.editor.closed'))

<div class="divide-y divide-stone-200 rounded-2xl bg-white shadow-sm ring-1 ring-stone-200">
    @foreach (range(1, 7) as $day)
        @php($ranges = $days[$day] ?? [])
        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:px-6" wire:key="day-{{ $day }}">
            <div class="w-32 shrink-0 pt-2 font-semibold text-ink">{{ __('hours.days.'.$day) }}</div>

            <div class="flex flex-1 flex-col gap-2">
                @if ($ranges === [])
                    <p class="pt-2 text-sm text-stone-600">
                        <x-ui.badge>{{ $emptyLabel }}</x-ui.badge>
                    </p>
                @endif

                @foreach ($ranges as $index => $range)
                    @php($startError = $errors->first("days.$day.$index.start"))
                    @php($endError = $errors->first("days.$day.$index.end"))
                    <div class="flex flex-col gap-1" wire:key="day-{{ $day }}-range-{{ $index }}">
                        @if ($readOnly)
                            <p class="pt-2 text-sm text-ink">{{ $range['start'] }}–{{ $range['end'] }}</p>
                        @else
                            <fieldset class="flex flex-wrap items-center gap-2">
                                <legend class="sr-only">{{ __('hours.editor.range_label', ['day' => __('hours.days.'.$day), 'number' => $index + 1]) }}</legend>
                                <label class="sr-only" for="range-{{ $day }}-{{ $index }}-start">{{ __('hours.editor.from') }}</label>
                                <input type="time" step="300" id="range-{{ $day }}-{{ $index }}-start"
                                       wire:model="days.{{ $day }}.{{ $index }}.start"
                                       @if ($startError) aria-invalid="true" aria-describedby="range-{{ $day }}-{{ $index }}-error" @endif
                                       @class([
                                           'rounded-xl border bg-white px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none',
                                           'border-red-600' => $startError,
                                           'border-stone-500' => ! $startError,
                                       ])>
                                <span aria-hidden="true" class="text-stone-600">–</span>
                                <label class="sr-only" for="range-{{ $day }}-{{ $index }}-end">{{ __('hours.editor.to') }}</label>
                                <input type="time" step="300" id="range-{{ $day }}-{{ $index }}-end"
                                       wire:model="days.{{ $day }}.{{ $index }}.end"
                                       @if ($endError) aria-invalid="true" aria-describedby="range-{{ $day }}-{{ $index }}-error" @endif
                                       @class([
                                           'rounded-xl border bg-white px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none',
                                           'border-red-600' => $endError,
                                           'border-stone-500' => ! $endError,
                                       ])>
                                <x-ui.button variant="ghost" size="sm" wire:click="removeRange({{ $day }}, {{ $index }})"
                                             aria-label="{{ __('hours.editor.remove_range') }}: {{ __('hours.days.'.$day) }} {{ $range['start'] }}–{{ $range['end'] }}">
                                    {{ __('hours.editor.remove_range') }}
                                </x-ui.button>
                            </fieldset>
                            @if ($startError || $endError)
                                <p id="range-{{ $day }}-{{ $index }}-error" class="text-sm font-medium text-red-700">{{ $startError ?: $endError }}</p>
                            @endif
                        @endif
                    </div>
                @endforeach

                @unless ($readOnly)
                    <div>
                        <x-ui.button variant="ghost" size="sm" wire:click="addRange({{ $day }})">
                            + {{ __('hours.editor.add_range') }}
                        </x-ui.button>
                    </div>
                @endunless
            </div>
        </div>
    @endforeach
</div>
