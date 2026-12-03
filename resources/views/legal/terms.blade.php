<x-layouts.public :title="__('legal.terms.title')">
    <article class="mx-auto flex max-w-2xl flex-col gap-4">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('legal.terms.title') }}</h1>
        <p class="text-sm text-stone-600">{{ __('legal.version', ['date' => \App\Support\DateFormat::date(\Illuminate\Support\Carbon::parse(config('avanti.legal.terms_version')))]) }}</p>
        <x-ui.card>
            <p>{{ __('legal.in_preparation') }}</p>
        </x-ui.card>
    </article>
</x-layouts.public>
