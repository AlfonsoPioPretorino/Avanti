<x-layouts.public :title="__('auth.register.title')">
    <div class="mx-auto flex max-w-md flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.register.heading') }}</h1>
            <p class="text-stone-600">{{ __('auth.register.intro') }}</p>
        </div>

        <x-ui.card>
            <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4" novalidate>
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input name="first_name" :label="__('auth.fields.first_name')" :value="old('first_name')" autocomplete="given-name" required autofocus />
                    <x-ui.input name="last_name" :label="__('auth.fields.last_name')" :value="old('last_name')" autocomplete="family-name" required />
                </div>
                <x-ui.input name="email" type="email" :label="__('auth.fields.email')" :value="old('email')" autocomplete="email" required />
                <x-ui.input name="phone" type="tel" :label="__('auth.fields.phone')" :hint="__('auth.fields.phone_hint')" :value="old('phone')" placeholder="+39 333 123 4567" autocomplete="tel" inputmode="tel" />
                <x-ui.input name="password" type="password" :label="__('auth.fields.password')" :hint="__('auth.fields.password_hint')" autocomplete="new-password" required />
                <x-ui.input name="password_confirmation" type="password" :label="__('auth.fields.password_confirmation')" autocomplete="new-password" required />

                <fieldset class="flex flex-col gap-3">
                    <legend class="mb-2 text-sm font-medium text-ink">{{ __('auth.register.consents') }}</legend>
                    @include('auth.partials.checkbox', [
                        'name' => 'accept_terms',
                        'required' => true,
                        'checked' => (bool) old('accept_terms'),
                        'label' => new \Illuminate\Support\HtmlString(__('auth.register.accept_terms', [
                            'link' => '<a href="'.e(route('legal.terms')).'" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline">'.e(__('auth.register.terms_link')).'<span class="sr-only"> '.e(__('ui.new_tab')).'</span></a>',
                        ])),
                    ])
                    @include('auth.partials.checkbox', [
                        'name' => 'accept_privacy',
                        'required' => true,
                        'checked' => (bool) old('accept_privacy'),
                        'label' => new \Illuminate\Support\HtmlString(__('auth.register.accept_privacy', [
                            'link' => '<a href="'.e(route('legal.privacy')).'" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline">'.e(__('auth.register.privacy_link')).'<span class="sr-only"> '.e(__('ui.new_tab')).'</span></a>',
                        ])),
                    ])
                    @include('auth.partials.checkbox', [
                        'name' => 'accept_marketing',
                        'checked' => (bool) old('accept_marketing'),
                        'label' => __('auth.register.accept_marketing'),
                    ])
                </fieldset>

                <x-ui.button type="submit" class="w-full">{{ __('auth.register.submit') }}</x-ui.button>
            </form>
        </x-ui.card>

        <p class="text-center text-sm text-stone-600">
            {{ __('auth.register.have_account') }}
            <a href="{{ route('login') }}" class="font-semibold text-brand-700 hover:underline">{{ __('auth.register.login_link') }}</a>
        </p>
    </div>
</x-layouts.public>
