<div>
    <x-ui.card>
        <x-slot:header>{{ __('account.avatar.title') }}</x-slot:header>
        <section aria-label="{{ __('account.avatar.title') }}" class="flex flex-wrap items-center gap-5" data-test="avatar-form">
            <x-ui.avatar :user="$user" size="xl" />
            <div class="flex min-w-0 flex-1 flex-col gap-2">
                <p class="text-sm text-stone-600">{{ __('account.avatar.hint') }}</p>
                @if ($hasMemberships)
                    <p class="text-sm text-stone-600">{{ __('account.avatar.staff_hint') }}</p>
                @endif
                <div class="flex flex-wrap gap-2">
                    <label class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl bg-white px-3 py-1.5 text-sm font-semibold text-ink ring-1 ring-stone-300 ring-inset hover:bg-stone-50 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand-700 sm:min-h-0">
                        {{ $user->avatar_path ? __('account.avatar.replace') : __('account.avatar.choose') }}
                        <input type="file" wire:model="avatar" accept="image/jpeg,image/png,image/webp" class="sr-only">
                    </label>
                    @if ($user->avatar_path)
                        <x-ui.button variant="ghost" size="sm" wire:click="removeAvatar">{{ __('account.avatar.remove') }}</x-ui.button>
                    @endif
                </div>
                <p wire:loading wire:target="avatar" class="text-sm text-stone-600">{{ __('account.avatar.uploading') }}</p>
                @error('avatar') <p class="text-sm font-medium text-red-700" role="alert">{{ $message }}</p> @enderror
            </div>
        </section>
    </x-ui.card>
</div>
