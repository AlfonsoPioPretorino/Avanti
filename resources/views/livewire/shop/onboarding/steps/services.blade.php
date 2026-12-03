<div class="flex flex-col gap-5">
    <p class="text-sm text-stone-600">{{ __('onboarding.services.intro') }}</p>

    @if ($services->isEmpty())
        <p class="rounded-xl bg-stone-50 px-4 py-3 text-sm text-stone-600 ring-1 ring-stone-200">{{ __('onboarding.services.empty') }}</p>
    @else
        <ul class="divide-y divide-stone-200 rounded-xl ring-1 ring-stone-200" aria-label="{{ __('onboarding.services.list_label') }}">
            @foreach ($services as $service)
                <li wire:key="service-{{ $service->id }}" class="flex items-center justify-between gap-3 px-4 py-3">
                    <span>
                        <span class="block font-medium text-ink">{{ $service->name }}</span>
                        <span class="block text-sm text-stone-600">
                            {{ __('onboarding.services.duration', ['minutes' => $service->duration_minutes]) }} ·
                            {{ $service->price_cents === null ? __('onboarding.services.price_on_request') : \App\Support\Money::format($service->price_cents) }}
                        </span>
                    </span>
                    <x-ui.button variant="ghost" size="sm" wire:click="removeService({{ $service->id }})"
                                 wire:confirm="{{ __('onboarding.services.remove_confirm', ['name' => $service->name]) }}"
                                 aria-label="{{ __('onboarding.services.remove') }}: {{ $service->name }}">
                        {{ __('onboarding.services.remove') }}
                    </x-ui.button>
                </li>
            @endforeach
        </ul>
    @endif

    <form wire:submit="addService" class="grid gap-4 rounded-xl bg-stone-50 p-4 ring-1 ring-stone-200 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-start" novalidate>
        <x-ui.input wire:model="serviceName" :label="__('onboarding.services.name')" maxlength="120" :placeholder="__('onboarding.services.name_placeholder')" required />
        <x-ui.input wire:model="serviceDuration" type="number" min="5" max="480" step="5" inputmode="numeric" :label="__('onboarding.services.duration_label')" required />
        <x-ui.input wire:model="servicePrice" inputmode="decimal" :label="__('onboarding.services.price')" :placeholder="__('onboarding.services.price_placeholder')" />
        <div class="sm:pt-7">
            <x-ui.button type="submit" variant="secondary">{{ __('onboarding.services.add') }}</x-ui.button>
        </div>
    </form>
    <p class="text-sm text-stone-600">{{ __('onboarding.services.more_hint') }}</p>
</div>
