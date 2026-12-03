<x-layouts.public :title="__('auth.login.title')">
    <div class="mx-auto flex max-w-md flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.login.heading') }}</h1>
            <p class="text-stone-600">{{ __('auth.login.intro') }}</p>
        </div>

        @include('auth.partials.status')

        <x-ui.card>
            <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4" novalidate>
                @csrf
                <x-ui.input name="email" type="email" :label="__('auth.fields.email')" :value="old('email')" autocomplete="email" required autofocus />
                <x-ui.input name="password" type="password" :label="__('auth.fields.password')" autocomplete="current-password" required />

                <div class="flex flex-wrap items-center justify-between gap-2">
                    @include('auth.partials.checkbox', ['name' => 'remember', 'label' => __('auth.fields.remember'), 'checked' => (bool) old('remember')])
                    <a href="{{ route('password.request') }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('auth.login.forgot') }}</a>
                </div>

                <x-ui.button type="submit" class="w-full">{{ __('auth.login.submit') }}</x-ui.button>
            </form>
        </x-ui.card>

        <p class="text-center text-sm text-stone-600">
            {{ __('auth.login.no_account') }}
            <a href="{{ route('register') }}" class="font-semibold text-brand-700 hover:underline">{{ __('auth.login.register_link') }}</a>
        </p>
    </div>
</x-layouts.public>
