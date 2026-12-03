<div class="mx-auto flex max-w-xl flex-col gap-6">
    <div>
        <a href="{{ route('shop.staff.index', ['shop' => $shop]) }}" class="text-sm font-medium text-brand-700 hover:underline">← {{ __('staff.create.back') }}</a>
        <h1 class="mt-2 text-2xl font-bold text-ink">{{ __('staff.create.title') }}</h1>
    </div>

    <form wire:submit="save" class="flex flex-col gap-6" novalidate>
        <x-ui.card>
            <fieldset class="flex flex-col gap-3">
                <legend class="mb-2 text-sm font-medium text-ink">{{ __('staff.create.mode_label') }}</legend>
                <label class="flex items-start gap-3 text-sm text-ink">
                    <input type="radio" wire:model.live="mode" value="invite" class="mt-0.5 size-5 border-stone-300 text-accent focus:ring-2 focus:ring-brand-700/30">
                    <span><span class="font-medium">{{ __('staff.create.mode_invite') }}</span>
                        <span class="block text-stone-600">{{ __('staff.create.mode_invite_help') }}</span></span>
                </label>
                <label class="flex items-start gap-3 text-sm text-ink">
                    <input type="radio" wire:model.live="mode" value="without_login" class="mt-0.5 size-5 border-stone-300 text-accent focus:ring-2 focus:ring-brand-700/30">
                    <span><span class="font-medium">{{ __('staff.create.mode_without_login') }}</span>
                        <span class="block text-stone-600">{{ __('staff.create.mode_without_login_help') }}</span></span>
                </label>
            </fieldset>
        </x-ui.card>

        <x-ui.card>
            <div class="flex flex-col gap-4">
                <x-ui.input wire:model="display_name" :label="__('staff.fields.display_name')" :hint="__('staff.create.display_name_hint')" maxlength="100" required />
                @if ($mode === 'invite')
                    <x-ui.input wire:model="email" type="email" :label="__('staff.fields.email')" autocomplete="off" required />
                @endif
            </div>
        </x-ui.card>

        <div class="flex justify-end">
            <x-ui.button type="submit">
                {{ $mode === 'invite' ? __('staff.create.submit_invite') : __('staff.create.submit_without_login') }}
            </x-ui.button>
        </div>
    </form>
</div>
