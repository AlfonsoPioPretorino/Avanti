<div class="mx-auto flex max-w-2xl flex-col gap-6">
    <div>
        <a href="{{ route('shop.services.index', ['shop' => $shop]) }}" class="text-sm font-medium text-brand-700 hover:underline">← {{ __('services.form.back') }}</a>
        <h1 class="mt-2 text-2xl font-bold text-ink">{{ $title }}</h1>
    </div>

    <form wire:submit="save" class="flex flex-col gap-6" novalidate>
        <x-ui.card>
            <div class="flex flex-col gap-4">
                <x-ui.input wire:model="name" :label="__('services.fields.name')" maxlength="120" required />

                <div class="flex flex-col gap-1.5">
                    <label for="field-description" class="text-sm font-medium text-ink">{{ __('services.fields.description') }}</label>
                    <textarea id="field-description" wire:model="description" rows="3" maxlength="2000"
                              class="block w-full rounded-xl border border-stone-500 bg-white px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                    @error('description') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                </div>

                <x-ui.select wire:model="service_category_id" :label="__('services.fields.category')"
                             :options="$this->categoryOptions" :selected="$service_category_id"
                             :placeholder="__('services.categories.uncategorised')" />
            </div>
        </x-ui.card>

        <x-ui.card>
            <x-slot:header>{{ __('services.form.time_section') }}</x-slot:header>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.input wire:model="duration_minutes" type="number" min="5" max="480" step="5" :label="__('services.fields.duration')" :hint="__('services.form.minutes_hint')" required />
                <x-ui.input wire:model="buffer_before_minutes" type="number" min="0" max="120" step="5" :label="__('services.fields.buffer_before')" />
                <x-ui.input wire:model="buffer_after_minutes" type="number" min="0" max="120" step="5" :label="__('services.fields.buffer_after')" />
            </div>
            <p class="mt-3 text-sm text-stone-600">{{ __('services.form.buffer_help') }}</p>
        </x-ui.card>

        <x-ui.card>
            <x-slot:header>{{ __('services.form.price_section') }}</x-slot:header>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input wire:model="price" inputmode="decimal" :label="__('services.fields.price')" :placeholder="__('services.form.price_placeholder')" :hint="__('services.form.price_hint')" />
                <x-ui.select wire:model="vat_rate" :label="__('services.fields.vat_rate')" :options="$this->vatOptions" :selected="$vat_rate" required />
            </div>
        </x-ui.card>

        <x-ui.card>
            <x-slot:header>{{ __('services.fields.staff') }}</x-slot:header>
            @if ($this->staffOptions->isEmpty())
                <p class="text-sm text-stone-600">{{ __('services.form.no_staff') }}</p>
            @else
                <fieldset>
                    <legend class="sr-only">{{ __('services.fields.staff') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($this->staffOptions as $member)
                            <label wire:key="staff-{{ $member->id }}" class="flex items-center gap-3 text-sm text-ink">
                                <input type="checkbox" wire:model="staff" value="{{ $member->id }}"
                                       class="size-5 rounded border-stone-500 text-accent focus:ring-2 focus:ring-brand-700/30">
                                <span class="inline-block size-3 rounded-full" style="background-color: {{ $member->calendar_color }}" aria-hidden="true"></span>
                                {{ $member->display_name }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif
            @error('staff') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
            @error('staff.*') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
        </x-ui.card>

        <x-ui.card>
            <label class="flex items-start gap-3 text-sm text-ink">
                <input type="checkbox" wire:model="is_active" class="mt-0.5 size-5 rounded border-stone-500 text-accent focus:ring-2 focus:ring-brand-700/30">
                <span>
                    <span class="font-medium">{{ __('services.fields.is_active') }}</span>
                    <span class="block text-stone-600">{{ __('services.form.active_help') }}</span>
                </span>
            </label>
        </x-ui.card>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
            @if ($serviceId !== null)
                <x-ui.button wire:click="delete" wire:confirm="{{ __('services.form.delete_confirm', ['name' => $name]) }}" variant="ghost">
                    {{ __('services.actions.delete') }}
                </x-ui.button>
            @else
                <span></span>
            @endif
            <x-ui.button type="submit">{{ __('services.actions.save') }}</x-ui.button>
        </div>
    </form>
</div>
