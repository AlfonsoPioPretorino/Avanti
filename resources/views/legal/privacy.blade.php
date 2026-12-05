<x-layouts.public :title="__('legal.privacy.title')">
    <article class="mx-auto flex max-w-2xl flex-col gap-4">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('legal.privacy.title') }}</h1>
        <p class="text-sm text-stone-600">{{ __('legal.version', ['date' => \App\Support\DateFormat::date(\Illuminate\Support\Carbon::parse(config('avanti.legal.privacy_version')))]) }}</p>
        <x-ui.card>
            <p>{{ __('legal.in_preparation') }}</p>
        </x-ui.card>
        <x-ui.card>
            <h2 class="mb-2 text-lg font-semibold">{{ __('legal.privacy.ratings.title') }}</h2>
            <p class="text-stone-700">{{ __('legal.privacy.ratings.text') }}</p>
        </x-ui.card>
        <x-ui.card>
            <h2 class="mb-2 text-lg font-semibold">{{ __('legal.privacy.feedback.title') }}</h2>
            <p class="text-stone-700">{{ __('legal.privacy.feedback.text') }}</p>
        </x-ui.card>
    </article>
</x-layouts.public>
