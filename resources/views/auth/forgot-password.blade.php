<x-layouts.public :title="__('auth.forgot.title')">
    <div class="mx-auto flex max-w-md flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.forgot.heading') }}</h1>
            <p class="text-stone-600">{{ __('auth.forgot.intro') }}</p>
        </div>

        @include('auth.partials.status')

        <x-ui.card>
            <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4" novalidate>
                @csrf
                <x-ui.input name="email" type="email" :label="__('auth.fields.email')" :value="old('email')" autocomplete="email" required autofocus />
                <x-ui.button type="submit" class="w-full">{{ __('auth.forgot.submit') }}</x-ui.button>
            </form>
        </x-ui.card>

        <p class="text-center text-sm">
            <a href="{{ route('login') }}" class="font-semibold text-brand-700 hover:underline">{{ __('auth.forgot.back') }}</a>
        </p>
    </div>
</x-layouts.public>
