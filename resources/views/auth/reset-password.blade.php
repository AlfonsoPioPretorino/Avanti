<x-layouts.public :title="__('auth.reset.title')">
    <div class="mx-auto flex max-w-md flex-col gap-6">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.reset.heading') }}</h1>

        <x-ui.card>
            <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4" novalidate>
                @csrf
                <input type="hidden" name="token" value="{{ $request->route('token') }}">
                <x-ui.input name="email" type="email" :label="__('auth.fields.email')" :value="old('email', $request->query('email'))" autocomplete="email" required />
                <x-ui.input name="password" type="password" :label="__('auth.fields.password')" :hint="__('auth.fields.password_hint')" autocomplete="new-password" required autofocus />
                <x-ui.input name="password_confirmation" type="password" :label="__('auth.fields.password_confirmation')" autocomplete="new-password" required />
                <x-ui.button type="submit" class="w-full">{{ __('auth.reset.submit') }}</x-ui.button>
            </form>
        </x-ui.card>
    </div>
</x-layouts.public>
