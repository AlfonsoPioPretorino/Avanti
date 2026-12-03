@php
    $word = __('account.delete.confirmation_word');
@endphp

<x-layouts.public :title="__('account.privacy.title')">
    <div class="mx-auto flex max-w-xl flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('account.privacy.title') }}</h1>
            <p class="text-stone-600">{{ __('account.privacy.intro') }}</p>
            <p class="text-sm"><a href="{{ route('legal.privacy') }}" class="font-semibold text-brand-700 underline">{{ __('account.privacy.policy_link') }}</a></p>
        </div>

        @include('account.partials.nav')

        <x-ui.card>
            <x-slot:header><h2 id="export-title">{{ __('account.export.title') }}</h2></x-slot:header>
            <form method="POST" action="{{ route('account.export') }}" class="flex flex-col gap-4" aria-labelledby="export-title" novalidate>
                @csrf
                <p class="text-sm text-stone-600">{{ __('account.export.intro') }}</p>
                <p class="text-sm text-stone-600">{{ __('account.export.excluded') }}</p>
                <x-ui.input name="export_password" type="password" :label="__('account.export.password')" :hint="__('account.export.password_hint')"
                            autocomplete="current-password" required />
                <div class="flex justify-end">
                    <x-ui.button type="submit" variant="secondary">{{ __('account.export.submit') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card class="ring-red-200">
            <x-slot:header><h2 id="delete-title" class="text-red-800">{{ __('account.delete.title') }}</h2></x-slot:header>
            <form method="POST" action="{{ route('account.destroy') }}" class="flex flex-col gap-4" aria-labelledby="delete-title" novalidate>
                @csrf
                @method('DELETE')
                <p class="text-sm font-medium">{{ __('account.delete.intro') }}</p>
                <ul class="flex list-disc flex-col gap-1 pl-5 text-sm text-stone-700">
                    @foreach (__('account.delete.consequences') as $line)
                        <li>{{ $line }}</li>
                    @endforeach
                </ul>
                <p class="text-sm text-stone-600">{{ __('account.delete.owner_warning') }}</p>

                @error('delete_account')
                    <div role="alert" class="rounded-xl border-l-4 border-red-700 bg-red-50 px-4 py-3 text-sm text-ink">{{ $message }}</div>
                @enderror

                <x-ui.input name="delete_password" type="password" :label="__('account.delete.password')" autocomplete="current-password" required />
                <x-ui.input name="delete_confirmation" :label="__('account.delete.confirmation', ['word' => $word])" autocomplete="off" autocapitalize="characters" spellcheck="false" required />
                <div class="flex justify-end">
                    <x-ui.button type="submit" variant="danger">{{ __('account.delete.submit') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.public>
