<div class="mx-auto max-w-3xl">
    <h1 class="text-2xl font-bold text-ink">{{ __('hours.opening.title') }}</h1>
    <p class="mt-2 mb-6 text-stone-600">{{ __('hours.opening.intro') }}</p>

    @include('livewire.shop.hours.partials.tabs')

    @unless ($canEdit)
        <p class="mb-4 text-sm text-stone-600">{{ __('hours.editor.read_only') }}</p>
    @endunless

    <form wire:submit="save" class="flex flex-col gap-4">
        @if ($canEdit)
            <div>
                <x-ui.button variant="secondary" size="sm" wire:click="copyMondayToWeekdays">
                    {{ __('hours.editor.copy_monday') }}
                </x-ui.button>
            </div>
        @endif

        @include('livewire.shop.hours.partials.weekly-editor', ['readOnly' => ! $canEdit])

        @if ($canEdit)
            <div class="flex justify-end">
                <x-ui.button type="submit">{{ __('hours.editor.save') }}</x-ui.button>
            </div>
        @endif
    </form>
</div>
