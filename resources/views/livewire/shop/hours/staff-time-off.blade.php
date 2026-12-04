<div class="mx-auto max-w-3xl">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h1 class="text-2xl font-bold text-ink">{{ __('hours.time_off.title', ['name' => $member->display_name]) }}</h1>
        <a href="{{ route('shop.staff.hours', ['shop' => $shop, 'member' => $member]) }}" wire:navigate class="text-sm font-semibold text-brand-700 hover:underline">
            {{ __('hours.time_off.hours_link') }}
        </a>
    </div>
    <p class="mt-2 mb-6 text-stone-600">{{ __('hours.time_off.intro', ['name' => $member->display_name]) }}</p>

    <div class="flex flex-col gap-6">
        <x-ui.card :padding="false">
            <x-slot:header>{{ __('hours.time_off.upcoming') }}</x-slot:header>
            @if ($timeOffs->isEmpty())
                <x-ui.empty-state icon="calendar" :title="__('hours.time_off.empty')">
                    @if ($canEdit)
                        {{ __('hours.time_off.empty_hint') }}
                        <x-slot:action>
                            <x-ui.button variant="secondary" href="#time-off-add">{{ __('hours.time_off.add') }}</x-ui.button>
                        </x-slot:action>
                    @endif
                </x-ui.empty-state>
            @else
                <ul class="divide-y divide-stone-200">
                    @foreach ($timeOffs as $timeOff)
                        @php($period = __('hours.time_off.period', [
                            'from' => \App\Support\DateFormat::dateTime($timeOff->starts_at, $timezone),
                            'to' => \App\Support\DateFormat::dateTime($timeOff->ends_at, $timezone),
                        ]))
                        <li class="flex items-center justify-between gap-3 px-5 py-3 sm:px-6" wire:key="time-off-{{ $timeOff->id }}">
                            <div>
                                <p class="font-medium text-ink">{{ $period }}</p>
                                @if ($timeOff->reason)
                                    <p class="text-sm text-stone-600">{{ $timeOff->reason }}</p>
                                @endif
                            </div>
                            @if ($canEdit)
                                <x-ui.button variant="ghost" size="sm"
                                             wire:click="delete({{ $timeOff->id }})"
                                             wire:confirm="{{ __('hours.time_off.delete_confirm') }}"
                                             aria-label="{{ __('hours.time_off.delete_label', ['period' => $period]) }}">
                                    {{ __('hours.time_off.delete') }}
                                </x-ui.button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        @if ($canEdit)
            <x-ui.card id="time-off-add" class="scroll-mt-4">
                <x-slot:header>{{ __('hours.time_off.add_title') }}</x-slot:header>
                <form wire:submit="add" class="grid gap-4 sm:grid-cols-2">
                    <label class="flex items-center gap-2 text-sm font-medium text-ink sm:col-span-2">
                        <input type="checkbox" wire:model.live="allDay" class="size-4 rounded border-stone-500 text-brand-700 focus:ring-brand-700">
                        {{ __('hours.time_off.all_day') }}
                    </label>
                    <x-ui.input type="date" wire:model="startDate" :label="__('hours.time_off.fields.start_date')" required />
                    @unless ($allDay)
                        <x-ui.input type="time" step="300" wire:model="startTime" :label="__('hours.time_off.fields.start_time')" required />
                    @endunless
                    <x-ui.input type="date" wire:model="endDate" :label="__('hours.time_off.fields.end_date')" />
                    @unless ($allDay)
                        <x-ui.input type="time" step="300" wire:model="endTime" :label="__('hours.time_off.fields.end_time')" required />
                    @else
                        @error('endTime')
                            <p class="text-sm font-medium text-red-700 sm:col-span-2" role="alert">{{ $message }}</p>
                        @enderror
                    @endunless
                    <div class="sm:col-span-2">
                        <x-ui.input wire:model="reason" maxlength="255" :label="__('hours.time_off.fields.reason')" :hint="__('hours.time_off.fields.reason_hint')" />
                    </div>
                    <div class="flex justify-end sm:col-span-2">
                        <x-ui.button type="submit">{{ __('hours.time_off.add') }}</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @else
            <p class="text-sm text-stone-600">{{ __('hours.time_off.read_only') }}</p>
        @endif
    </div>
</div>
