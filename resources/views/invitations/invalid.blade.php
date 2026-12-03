<x-layouts.public :title="__('staff.invitation.invalid_title')">
    <div class="mx-auto flex max-w-md flex-col gap-6">
        <x-ui.card>
            <div class="flex flex-col gap-3">
                <h1 class="text-xl font-semibold tracking-tight">{{ __('staff.invitation.invalid_title') }}</h1>
                <p class="text-stone-700">{{ __('staff.invitation.state.invalid') }}</p>
                <x-ui.button :href="url('/')" variant="secondary">{{ __('staff.invitation.go_home') }}</x-ui.button>
            </div>
        </x-ui.card>
    </div>
</x-layouts.public>
