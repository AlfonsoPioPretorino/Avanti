<div class="grid gap-5">
    <p class="text-sm text-stone-600">{{ __('onboarding.basics.intro') }}</p>
    <x-ui.input wire:model="name" :label="__('onboarding.fields.name')" maxlength="120" required />
    <x-ui.select wire:model="category_id" :label="__('onboarding.fields.category')" :options="$categories"
                 :selected="$category_id" :placeholder="true" required />
    <div class="flex flex-col gap-1.5">
        <label for="wizard-description" class="text-sm font-medium text-ink">{{ __('onboarding.fields.description') }}</label>
        <textarea id="wizard-description" wire:model="description" rows="4" maxlength="2000"
                  aria-describedby="wizard-description-hint"
                  class="block w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
        <p id="wizard-description-hint" class="text-sm text-stone-600">{{ __('onboarding.fields.description_hint') }}</p>
        @error('description') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
    </div>
</div>
