<div class="flex flex-col gap-4">
    <p class="text-sm text-stone-600">{{ __('onboarding.hours.intro') }}</p>
    <div>
        <x-ui.button variant="secondary" size="sm" wire:click="copyMondayToWeekdays">{{ __('hours.editor.copy_monday') }}</x-ui.button>
    </div>
    @error('days') <p class="text-sm font-medium text-red-700" role="alert">{{ $message }}</p> @enderror
    @include('livewire.shop.hours.partials.weekly-editor', ['readOnly' => false])
</div>
