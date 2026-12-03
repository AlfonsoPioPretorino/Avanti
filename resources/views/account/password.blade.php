<x-layouts.public :title="__('account.password.title')">
    <div class="mx-auto flex max-w-xl flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('account.password.title') }}</h1>
            <p class="text-stone-600">{{ __('account.password.intro') }}</p>
        </div>

        @include('account.partials.nav')
        @include('auth.partials.status')

        <x-ui.card>
            <form method="POST" action="{{ route('user-password.update') }}" class="flex flex-col gap-4" novalidate>
                @csrf
                @method('PUT')
                <x-ui.input name="current_password" type="password" :label="__('account.password.current')" autocomplete="current-password" required />
                <x-ui.input name="password" type="password" :label="__('account.password.new')" :hint="__('auth.fields.password_hint')" autocomplete="new-password" required />
                <x-ui.input name="password_confirmation" type="password" :label="__('account.password.confirm')" autocomplete="new-password" required />
                <div class="flex justify-end">
                    <x-ui.button type="submit">{{ __('account.password.submit') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.public>
