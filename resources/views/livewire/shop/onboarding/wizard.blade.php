{{-- Onboarding wizard (App\Livewire\Shop\Onboarding\Wizard). One partial per step in ./steps. --}}
@php($total = count($steps))

<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div>
        <h1 class="text-2xl font-bold text-ink">{{ __('onboarding.wizard.title') }}</h1>
        <p class="mt-1 text-stone-600">{{ __('onboarding.wizard.intro') }}</p>
    </div>

    {{-- Progress: "Passo n di 8" for everyone, clickable step list on larger screens. --}}
    <nav aria-label="{{ __('onboarding.wizard.progress_label') }}" class="flex flex-col gap-3">
        <p class="text-sm font-semibold text-ink" aria-live="polite">
            {{ __('onboarding.wizard.step_of', ['current' => $step, 'total' => $total]) }}:
            {{ __('onboarding.steps.'.$stepKey) }}
        </p>
        <div class="h-2 overflow-hidden rounded-full bg-stone-200" role="progressbar"
             aria-valuemin="1" aria-valuemax="{{ $total }}" aria-valuenow="{{ $step }}"
             aria-valuetext="{{ __('onboarding.wizard.step_of', ['current' => $step, 'total' => $total]) }}">
            <div class="h-full rounded-full bg-accent transition-all" style="width: {{ round($step / $total * 100) }}%"></div>
        </div>
        <ol class="hidden flex-wrap gap-2 sm:flex">
            @foreach ($steps as $number => $key)
                @php($done = array_key_exists($key, $checklist->items) && $checklist->isDone($key))
                <li wire:key="nav-{{ $number }}">
                    <button type="button" wire:click="goTo({{ $number }})"
                            @if ($number === $step) aria-current="step" @endif
                            @class([
                                'rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700',
                                'bg-ink text-white ring-ink' => $number === $step,
                                'bg-white text-ink ring-stone-300 hover:bg-stone-50' => $number !== $step,
                            ])>
                        {{ $number }}. {{ __('onboarding.steps.'.$key) }}
                        @if ($done) <span aria-hidden="true">✓</span><span class="sr-only">({{ __('onboarding.checklist.done') }})</span> @endif
                    </button>
                </li>
            @endforeach
        </ol>
    </nav>

    @if ($justPublished)
        @include('livewire.shop.onboarding.steps.published')
    @else
        <x-ui.card>
            <x-slot:header>{{ __('onboarding.steps.'.$stepKey) }}</x-slot:header>

            @include('livewire.shop.onboarding.steps.'.$stepKey)

            @if ($stepKey !== 'publish')
                <x-slot:footer class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        @if ($step > 1)
                            <x-ui.button variant="secondary" wire:click="back">{{ __('onboarding.wizard.back') }}</x-ui.button>
                        @endif
                    </div>
                    <div class="flex flex-col-reverse gap-3 sm:flex-row">
                        @if ($skippable)
                            <x-ui.button variant="ghost" wire:click="skip">{{ __('onboarding.wizard.skip') }}</x-ui.button>
                        @endif
                        <x-ui.button wire:click="next">{{ __('onboarding.wizard.next') }}</x-ui.button>
                    </div>
                </x-slot:footer>
            @else
                <x-slot:footer class="flex justify-start">
                    <x-ui.button variant="secondary" wire:click="back">{{ __('onboarding.wizard.back') }}</x-ui.button>
                </x-slot:footer>
            @endif
        </x-ui.card>
    @endif
</div>
