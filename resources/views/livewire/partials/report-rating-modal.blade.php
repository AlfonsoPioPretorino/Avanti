{{-- "Segnala" modal shared by the public ratings and the owner's page. The component has report(), $reason, $note. --}}
<x-ui.modal name="report-rating" :title="__('ratings.report.title')">
    <form wire:submit="report" class="flex flex-col gap-4" novalidate>
        <p class="text-sm text-stone-700">{{ __('ratings.report.intro') }}</p>
        <fieldset class="flex flex-col gap-2" @error('reason') aria-describedby="report-reason-error" @enderror>
            <legend class="mb-1 text-sm font-medium text-ink">{{ __('ratings.report.reason') }}</legend>
            @foreach ($reasons as $value => $label)
                <label class="flex min-h-11 items-center gap-3 rounded-xl px-3 ring-1 ring-stone-200 has-[:checked]:bg-brand-50 has-[:checked]:ring-brand-700 sm:min-h-10">
                    <input type="radio" wire:model="reason" name="report-reason" value="{{ $value }}" class="size-4 text-brand-700 focus:ring-brand-700">
                    <span class="text-sm text-ink">{{ $label }}</span>
                </label>
            @endforeach
            @error('reason') <p id="report-reason-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
        </fieldset>
        <div class="flex flex-col gap-1.5">
            <label for="report-note" class="text-sm font-medium text-ink">{{ __('ratings.report.note') }}</label>
            <textarea id="report-note" wire:model="note" rows="2" maxlength="{{ $noteMax }}"
                      @error('note') aria-invalid="true" aria-describedby="report-note-error" @enderror
                      class="block w-full rounded-xl border border-stone-500 px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
            @error('note') <p id="report-note-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-ui.button variant="ghost" x-on:click="$dispatch('close-modal', 'report-rating')">{{ __('ratings.report.cancel') }}</x-ui.button>
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="report">{{ __('ratings.report.submit') }}</x-ui.button>
        </div>
    </form>
</x-ui.modal>
