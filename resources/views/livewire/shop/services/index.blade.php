@php
    $groups = $this->servicesByCategory;
    $sections = $this->categories->map(fn ($category) => ['category' => $category, 'services' => $groups->get((string) $category->id, collect())]);
    $uncategorised = $groups->get('', collect());
    $canManage = $this->canManage;
@endphp

<div class="mx-auto flex max-w-4xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-ink">{{ __('services.index.title') }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ __('services.index.intro') }}</p>
        </div>
        @if ($canManage)
            <x-ui.button :href="route('shop.services.create', ['shop' => $shop])">{{ __('services.index.add') }}</x-ui.button>
        @endif
    </div>

    @if ($canManage)
        <x-ui.card>
            <form wire:submit="createCategory" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="flex-1">
                    <x-ui.input wire:model="newCategoryName" :label="__('services.categories.new_label')" :placeholder="__('services.categories.new_placeholder')" maxlength="100" />
                </div>
                <x-ui.button type="submit" variant="secondary">{{ __('services.categories.add') }}</x-ui.button>
            </form>
        </x-ui.card>
    @endif

    @if ($groups->isEmpty() && $this->categories->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="list" :title="__('services.index.empty_title')" compact>
                {{ __('services.index.empty') }}
                @if ($canManage)
                    <x-slot:action>
                        <x-ui.button :href="route('shop.services.create', ['shop' => $shop])">{{ __('services.index.add') }}</x-ui.button>
                    </x-slot:action>
                @endif
            </x-ui.empty-state>
        </x-ui.card>
    @endif

    @foreach ($sections as $section)
        @php($category = $section['category'])
        <section wire:key="category-{{ $category->id }}" aria-labelledby="category-{{ $category->id }}-title">
            <x-ui.card :padding="false">
                <x-slot:header class="flex flex-wrap items-center justify-between gap-2">
                    @if ($editingCategoryId === $category->id)
                        <form wire:submit="saveCategory" class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-end">
                            <div class="flex-1">
                                <x-ui.input wire:model="editingCategoryName" :label="__('services.categories.rename_label')" maxlength="100" autofocus />
                            </div>
                            <div class="flex gap-2">
                                <x-ui.button type="submit" size="sm">{{ __('services.actions.save') }}</x-ui.button>
                                <x-ui.button wire:click="cancelEditCategory" variant="secondary" size="sm">{{ __('services.actions.cancel') }}</x-ui.button>
                            </div>
                        </form>
                    @else
                        <h2 id="category-{{ $category->id }}-title">{{ $category->name }}</h2>
                        @if ($canManage)
                            <div class="flex flex-wrap items-center gap-1">
                                <x-ui.button wire:click="moveCategory({{ $category->id }}, -1)" variant="ghost" size="sm" class="min-w-11 sm:min-w-9" :disabled="$loop->first" :aria-label="__('services.actions.move_up_named', ['name' => $category->name])">↑</x-ui.button>
                                <x-ui.button wire:click="moveCategory({{ $category->id }}, 1)" variant="ghost" size="sm" class="min-w-11 sm:min-w-9" :disabled="$loop->last" :aria-label="__('services.actions.move_down_named', ['name' => $category->name])">↓</x-ui.button>
                                <x-ui.button wire:click="editCategory({{ $category->id }})" variant="ghost" size="sm">{{ __('services.categories.rename') }}</x-ui.button>
                                <x-ui.button wire:click="deleteCategory({{ $category->id }})"
                                             wire:confirm="{{ __('services.categories.delete_confirm', ['name' => $category->name]) }}"
                                             variant="ghost" size="sm">{{ __('services.categories.delete') }}</x-ui.button>
                            </div>
                        @endif
                    @endif
                </x-slot:header>

                @include('livewire.shop.services.partials.list', ['services' => $section['services'], 'canManage' => $canManage])
            </x-ui.card>
        </section>
    @endforeach

    @if ($uncategorised->isNotEmpty())
        <section aria-labelledby="category-none-title">
            <x-ui.card :padding="false">
                <x-slot:header>
                    <h2 id="category-none-title">{{ __('services.categories.uncategorised') }}</h2>
                </x-slot:header>

                @include('livewire.shop.services.partials.list', ['services' => $uncategorised, 'canManage' => $canManage])
            </x-ui.card>
        </section>
    @endif
</div>
