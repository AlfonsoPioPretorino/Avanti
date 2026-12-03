{{--
    Onboarding checklist (App\Domain\Onboarding\OnboardingChecklist). Used by the wizard's publish step
    and the shop dashboard. Variables: $checklist, $linkSteps (bool: wire:click goTo in the wizard,
    otherwise links to the wizard route).
--}}
@php($stepNumbers = array_flip(\App\Livewire\Shop\Onboarding\Wizard::STEPS))

<ul class="flex flex-col gap-2">
    @foreach ($checklist->items as $item => $done)
        <li wire:key="check-{{ $item }}" class="flex items-center justify-between gap-3 text-sm">
            <span class="flex items-center gap-2">
                @if ($done)
                    <span class="flex size-5 items-center justify-center rounded-full bg-green-100 text-xs text-green-800" aria-hidden="true">✓</span>
                @else
                    <span class="size-5 rounded-full ring-2 ring-stone-300 ring-inset" aria-hidden="true"></span>
                @endif
                <span @class(['text-ink', 'text-stone-600' => $done])>{{ \App\Domain\Onboarding\OnboardingChecklist::label($item) }}</span>
                <span class="sr-only">({{ $done ? __('onboarding.checklist.done') : __('onboarding.checklist.todo') }})</span>
                @if (\App\Domain\Onboarding\OnboardingChecklist::isOptional($item))
                    <x-ui.badge>{{ __('onboarding.checklist.optional') }}</x-ui.badge>
                @endif
            </span>
            @unless ($done)
                @if ($linkSteps)
                    <x-ui.button variant="ghost" size="sm" wire:click="goTo({{ $stepNumbers[$item] }})">{{ __('onboarding.checklist.complete') }}</x-ui.button>
                @else
                    <a href="{{ route('shop.onboarding', ['shop' => $shop, 'passo' => $stepNumbers[$item]]) }}"
                       class="font-medium text-brand-700 hover:underline">{{ __('onboarding.checklist.complete') }}</a>
                @endif
            @endunless
        </li>
    @endforeach
</ul>
