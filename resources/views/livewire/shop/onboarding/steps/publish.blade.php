<div class="flex flex-col gap-5">
    @if ($shop->is_published)
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.badge variant="success">{{ __('onboarding.publish.published_badge') }}</x-ui.badge>
            <a href="{{ $publicUrl }}" class="text-sm font-medium break-all text-brand-700 hover:underline">{{ $publicUrl }}</a>
        </div>
        <p class="text-sm text-stone-600">{{ __('onboarding.publish.already_published') }}</p>
    @else
        <p class="text-sm text-stone-600">{{ __('onboarding.publish.intro') }}</p>
    @endif

    @include('livewire.shop.onboarding.partials.checklist', ['checklist' => $checklist, 'linkSteps' => true])

    @error('publish')
        <div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-600/30" role="alert">
            <ul class="list-disc pl-5">
                @foreach ($errors->get('publish') as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @enderror

    <div class="flex flex-wrap gap-3">
        @if ($shop->is_published)
            <x-ui.button variant="secondary" wire:click="unpublish" wire:confirm="{{ __('onboarding.publish.unpublish_confirm') }}">
                {{ __('onboarding.publish.unpublish') }}
            </x-ui.button>
        @else
            <x-ui.button size="lg" wire:click="publish" :disabled="! $checklist->canPublish()">{{ __('onboarding.publish.button') }}</x-ui.button>
        @endif
    </div>
</div>
