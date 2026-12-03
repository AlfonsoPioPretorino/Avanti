<div class="mx-auto flex max-w-xl flex-col gap-6">
    <div>
        <p class="text-sm font-semibold text-brand-700">{{ __('onboarding.wizard.step_of', ['current' => 1, 'total' => count(\App\Livewire\Shop\Onboarding\Wizard::STEPS)]) }}</p>
        <h1 class="mt-1 text-2xl font-bold text-ink">{{ __('onboarding.create.title') }}</h1>
        <p class="mt-2 text-stone-600">{{ __('onboarding.create.intro') }}</p>
    </div>

    <form wire:submit="save" novalidate>
        <x-ui.card>
            <div class="grid gap-5">
                <x-ui.input wire:model="name" :label="__('onboarding.fields.name')" maxlength="120" required autofocus />
                <x-ui.select wire:model="category_id" :label="__('onboarding.fields.category')" :options="$categories"
                             :selected="$category_id" :placeholder="true" required />
                <div class="flex flex-col gap-1.5">
                    <label for="new-shop-description" class="text-sm font-medium text-ink">{{ __('onboarding.fields.description') }}</label>
                    <textarea id="new-shop-description" wire:model="description" rows="3" maxlength="2000"
                              aria-describedby="new-shop-description-hint"
                              class="block w-full rounded-xl border border-stone-500 bg-white px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                    <p id="new-shop-description-hint" class="text-sm text-stone-600">{{ __('onboarding.fields.description_hint') }}</p>
                    @error('description') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                </div>
                <p class="text-sm text-stone-600">{{ __('onboarding.create.draft_note') }}</p>
            </div>
            <x-slot:footer class="flex justify-end">
                <x-ui.button type="submit">{{ __('onboarding.create.submit') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.card>
    </form>
</div>
