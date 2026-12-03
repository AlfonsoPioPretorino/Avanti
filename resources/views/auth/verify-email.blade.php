<x-layouts.public :title="__('auth.verify.title')">
    <div class="mx-auto flex max-w-md flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.verify.heading') }}</h1>
            <p class="text-stone-600">{{ __('auth.verify.intro') }}</p>
        </div>

        @include('auth.partials.status')

        <x-ui.card>
            <div class="flex flex-col gap-4">
                <p class="text-sm text-stone-600">{{ __('auth.verify.hint') }}</p>
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <x-ui.button type="submit" variant="secondary" class="w-full">{{ __('auth.verify.resend') }}</x-ui.button>
                </form>
            </div>
        </x-ui.card>
    </div>
</x-layouts.public>
