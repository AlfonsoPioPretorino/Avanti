<x-layouts.public :title="__('auth.confirm.title')">
    <div class="mx-auto flex max-w-md flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.confirm.title') }}</h1>
            <p class="text-stone-600">{{ __('auth.confirm.intro') }}</p>
        </div>

        <x-ui.card>
            <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-4" novalidate>
                @csrf
                <x-ui.input name="password" type="password" :label="__('auth.fields.password')" autocomplete="current-password" required autofocus />
                <x-ui.button type="submit" class="w-full">{{ __('auth.confirm.submit') }}</x-ui.button>
            </form>
        </x-ui.card>
    </div>
</x-layouts.public>
