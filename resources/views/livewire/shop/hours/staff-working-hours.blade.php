<div class="mx-auto max-w-3xl">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h1 class="text-2xl font-bold text-ink">{{ __('hours.working.title', ['name' => $member->display_name]) }}</h1>
        <a href="{{ route('shop.staff.time-off', ['shop' => $shop, 'member' => $member]) }}" wire:navigate class="text-sm font-semibold text-brand-700 hover:underline">
            {{ __('hours.working.time_off_link') }}
        </a>
    </div>
    <p class="mt-2 mb-6 text-stone-600">{{ __('hours.working.intro', ['name' => $member->display_name]) }}</p>

    @unless ($canEdit)
        <p class="mb-4 text-sm text-stone-600">{{ __('hours.editor.read_only') }}</p>
    @endunless

    <form wire:submit="save" class="flex flex-col gap-4">
        @if ($canEdit)
            <label class="flex items-start gap-3 rounded-2xl bg-stone-50 px-5 py-4 ring-1 ring-stone-200">
                <input type="checkbox" wire:model.live="useShopHours"
                       class="mt-1 size-4 rounded border-stone-500 text-brand-700 focus:ring-brand-700">
                <span>
                    <span class="block font-semibold text-ink">{{ __('hours.working.use_shop_hours') }}</span>
                    <span class="block text-sm text-stone-600">{{ __('hours.working.use_shop_hours_hint') }}</span>
                </span>
            </label>
        @elseif ($useShopHours)
            <p class="text-sm text-stone-700">{{ __('hours.working.use_shop_hours_hint') }}</p>
        @endif

        @error('days')
            <p class="text-sm font-medium text-red-700" role="alert">{{ $message }}</p>
        @enderror

        @if ($daysOutside !== [])
            <div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-600/30" role="status">
                {{ __('hours.working.outside_warning', ['days' => collect($daysOutside)->map(fn (int $d) => \App\Support\DateFormat::weekdaysShort()[$d])->implode(', ')]) }}
            </div>
        @endif

        @if ($useShopHours)
            <h2 class="text-sm font-semibold text-stone-700">{{ __('hours.working.shop_hours') }}</h2>
            @include('livewire.shop.hours.partials.weekly-editor', ['readOnly' => true, 'days' => $openingHours->toArray()])
        @else
            @if ($canEdit)
                <div>
                    <x-ui.button variant="secondary" size="sm" wire:click="copyMondayToWeekdays">
                        {{ __('hours.editor.copy_monday') }}
                    </x-ui.button>
                </div>
            @endif
            @include('livewire.shop.hours.partials.weekly-editor', ['readOnly' => ! $canEdit, 'emptyLabel' => __('hours.editor.not_working')])
        @endif

        @if ($canEdit)
            <div class="flex justify-end">
                <x-ui.button type="submit">{{ __('hours.editor.save') }}</x-ui.button>
            </div>
        @endif
    </form>
</div>
