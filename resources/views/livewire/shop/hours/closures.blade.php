<div class="mx-auto max-w-3xl">
    @php($formatDate = fn ($date) => $date->format('d/m/Y'))
    <h1 class="text-2xl font-bold text-ink">{{ __('hours.closures.title') }}</h1>
    <p class="mt-2 mb-6 text-stone-600">{{ __('hours.closures.intro') }}</p>

    @include('livewire.shop.hours.partials.tabs')

    <div class="flex flex-col gap-6">
        <x-ui.card :padding="false">
            <x-slot:header>{{ __('hours.closures.upcoming') }}</x-slot:header>
            @if ($closures->isEmpty())
                <x-ui.empty-state icon="calendar" :title="__('hours.closures.empty')">
                    @if ($canEdit)
                        {{ __('hours.closures.empty_hint') }}
                        <x-slot:action>
                            <x-ui.button variant="secondary" href="#closure-add">{{ __('hours.closures.add') }}</x-ui.button>
                        </x-slot:action>
                    @endif
                </x-ui.empty-state>
            @else
                <ul class="divide-y divide-stone-200">
                    @foreach ($closures as $closure)
                        @php($dates = $closure->starts_on->equalTo($closure->ends_on)
                            ? __('hours.closures.single_day', ['date' => $formatDate($closure->starts_on)])
                            : __('hours.closures.range', ['from' => $formatDate($closure->starts_on), 'to' => $formatDate($closure->ends_on)]))
                        <li class="flex items-center justify-between gap-3 px-5 py-3 sm:px-6" wire:key="closure-{{ $closure->id }}">
                            <div>
                                <p class="font-medium text-ink">
                                    {{ $dates }}
                                    @if ($closure->isPartial())
                                        <span class="text-stone-600">· {{ __('hours.closures.time_range', ['range' => $closure->timeLabel()]) }}</span>
                                    @endif
                                </p>
                                <p class="text-sm text-stone-600">
                                    {{ $closure->reason ?? $closure->source->label() }}
                                    @if ($closure->source === \App\Enums\ClosureSource::Holiday)
                                        <x-ui.badge variant="brand" class="ml-1">{{ $closure->source->label() }}</x-ui.badge>
                                    @endif
                                </p>
                            </div>
                            @if ($canEdit)
                                <x-ui.button variant="ghost" size="sm"
                                             wire:click="delete({{ $closure->id }})"
                                             wire:confirm="{{ __('hours.closures.delete_confirm') }}"
                                             aria-label="{{ __('hours.closures.delete_label', ['dates' => $dates]) }}">
                                    {{ __('hours.closures.delete') }}
                                </x-ui.button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        @if ($canEdit)
            <x-ui.card id="closure-add" class="scroll-mt-4">
                <x-slot:header>{{ __('hours.closures.add_title') }}</x-slot:header>
                <form wire:submit="add" class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input type="date" wire:model="startsOn" :label="__('hours.closures.fields.starts_on')" required />
                    <x-ui.input type="date" wire:model="endsOn" :label="__('hours.closures.fields.ends_on')" :hint="__('hours.closures.fields.ends_on_hint')" />
                    <label class="flex items-start gap-2 text-sm font-medium text-ink sm:col-span-2">
                        <input type="checkbox" wire:model.live="partial" data-test="closure-partial" class="mt-0.5 size-4 rounded border-stone-500 text-brand-700 focus:ring-brand-700">
                        <span>
                            {{ __('hours.closures.fields.partial') }}
                            <span class="block font-normal text-stone-600">{{ __('hours.closures.fields.partial_hint') }}</span>
                        </span>
                    </label>
                    @if ($partial)
                        <x-ui.input type="time" step="300" wire:model="fromTime" :label="__('hours.closures.fields.from_time')" required />
                        <x-ui.input type="time" step="300" wire:model="toTime" :label="__('hours.closures.fields.to_time')" required />
                    @endif
                    <div class="sm:col-span-2">
                        <x-ui.input wire:model="reason" maxlength="255" :label="__('hours.closures.fields.reason')" :hint="__('hours.closures.fields.reason_hint')" />
                    </div>
                    <div class="flex justify-end sm:col-span-2">
                        <x-ui.button type="submit">{{ __('hours.closures.add') }}</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            <x-ui.card :padding="false">
                <x-slot:header class="flex items-center justify-between gap-3">
                    <span>{{ __('hours.holidays.title') }}</span>
                    @if ($suggestions !== [])
                        <x-ui.button variant="secondary" size="sm" wire:click="acceptAllHolidays">{{ __('hours.holidays.accept_all') }}</x-ui.button>
                    @endif
                </x-slot:header>
                <p class="px-5 pt-4 text-sm text-stone-600 sm:px-6">{{ __('hours.holidays.intro') }}</p>
                @if ($suggestions === [])
                    <x-ui.empty-state :title="__('hours.holidays.empty')" compact class="px-5 py-5 sm:px-6" />
                @else
                    <ul class="divide-y divide-stone-200">
                        @foreach ($suggestions as $holiday)
                            <li class="flex items-center justify-between gap-3 px-5 py-3 sm:px-6" wire:key="holiday-{{ $holiday['id'] }}">
                                <div>
                                    <p class="font-medium text-ink">{{ $holiday['name'] }}</p>
                                    <p class="text-sm text-stone-600">{{ $formatDate($holiday['date']) }}</p>
                                </div>
                                <x-ui.button variant="ghost" size="sm" wire:click="acceptHoliday('{{ $holiday['id'] }}')"
                                             aria-label="{{ __('hours.holidays.accept_label', ['name' => $holiday['name'], 'date' => $formatDate($holiday['date'])]) }}">
                                    {{ __('hours.holidays.accept') }}
                                </x-ui.button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        @endif
    </div>
</div>
