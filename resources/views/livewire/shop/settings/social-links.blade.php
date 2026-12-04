<div class="mx-auto max-w-3xl">
    @include('livewire.shop.settings.partials.tabs', ['current' => 'shop.settings.social'])

    <form wire:submit="save" novalidate>
        <x-ui.card>
            <x-slot:header>{{ __('settings.social.title') }}</x-slot:header>

            <p class="mb-5 text-sm text-stone-600">{{ __('settings.social.intro') }}</p>

            <div class="grid gap-5">
                @foreach ($networks as $network)
                    <div>
                        <x-ui.input wire:model="{{ $network }}"
                                    :type="$network === 'whatsapp' ? 'tel' : 'text'"
                                    :label="__('settings.social.'.$network)"
                                    :hint="$network === 'whatsapp' ? __('settings.social.whatsapp_hint') : null"
                                    :placeholder="$network === 'whatsapp' ? __('settings.social.whatsapp_placeholder') : __('settings.social.handle_placeholder')" />
                        @if (str_starts_with($this->{$network}, 'https://') && ! $errors->has($network))
                            <a href="{{ $this->{$network} }}" target="_blank" rel="noopener noreferrer"
                               class="mt-1 inline-block text-sm font-medium text-brand-700 underline-offset-2 hover:underline">
                                {{ __('settings.social.open') }} <span class="sr-only">{{ __('settings.social.'.$network) }} {{ __('ui.new_tab') }}</span>
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>

            <x-slot:footer class="flex justify-end">
                <x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.card>
    </form>
</div>
