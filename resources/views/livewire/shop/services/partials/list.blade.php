{{-- Service rows of one category. Params: $services (Collection<Service>), $canManage (bool). --}}
@if ($services->isEmpty())
    <p class="px-5 py-4 text-sm text-stone-600 sm:px-6">{{ __('services.index.category_empty') }}</p>
@else
    <ul class="divide-y divide-stone-200">
        @foreach ($services as $service)
            <li wire:key="service-{{ $service->id }}" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div class="min-w-0">
                    <p class="flex flex-wrap items-center gap-2 font-medium text-ink">
                        <span class="truncate">{{ $service->name }}</span>
                        @unless ($service->is_active)
                            <x-ui.badge>{{ __('services.index.inactive') }}</x-ui.badge>
                        @endunless
                    </p>
                    <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-stone-600">
                        <span>{{ __('services.index.duration', ['minutes' => $service->duration_minutes]) }}</span>
                        <span class="whitespace-nowrap">
                            {{ $service->price_cents === null ? __('services.price_on_request') : \App\Support\Money::format($service->price_cents) }}
                        </span>
                        <span>{{ trans_choice('services.index.staff_count', $service->staff_count, ['count' => $service->staff_count]) }}</span>
                    </p>
                </div>

                @if ($canManage)
                    <div class="flex flex-wrap items-center gap-1">
                        <x-ui.button wire:click="moveService({{ $service->id }}, -1)" variant="ghost" size="sm" class="min-w-11 sm:min-w-9" :disabled="$loop->first" :aria-label="__('services.actions.move_up_named', ['name' => $service->name])">↑</x-ui.button>
                        <x-ui.button wire:click="moveService({{ $service->id }}, 1)" variant="ghost" size="sm" class="min-w-11 sm:min-w-9" :disabled="$loop->last" :aria-label="__('services.actions.move_down_named', ['name' => $service->name])">↓</x-ui.button>
                        <x-ui.button wire:click="toggleActive({{ $service->id }})" variant="ghost" size="sm">
                            {{ $service->is_active ? __('services.actions.deactivate') : __('services.actions.activate') }}
                        </x-ui.button>
                        <x-ui.button :href="route('shop.services.edit', ['shop' => $shop, 'service' => $service->id])" variant="secondary" size="sm">{{ __('services.actions.edit') }}</x-ui.button>
                        <x-ui.button wire:click="deleteService({{ $service->id }})"
                                     wire:confirm="{{ __('services.form.delete_confirm', ['name' => $service->name]) }}"
                                     variant="ghost" size="sm">{{ __('services.actions.delete') }}</x-ui.button>
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
