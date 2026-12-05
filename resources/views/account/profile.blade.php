@php
    /** @var \App\Models\User $user */
    $user = auth()->user();
    $marketing = old('marketing', $user->hasGrantedConsent(\App\Enums\ConsentType::Marketing));
    $reminders = old('notify_reminders', $user->notify_reminders);
    $ratingMails = old('notify_rating_invitations', $user->notify_rating_invitations);
@endphp

<x-layouts.public :title="__('account.profile.title')">
    <div class="mx-auto flex max-w-xl flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('account.profile.title') }}</h1>
            <p class="text-stone-600">{{ __('account.profile.intro') }}</p>
        </div>

        @include('account.partials.nav')
        @include('auth.partials.status')

        @unless ($user->hasVerifiedEmail())
            <div class="flex flex-col gap-2 rounded-xl border-l-4 border-brand-700 bg-brand-50 px-4 py-3 text-sm">
                <p>{{ __('account.profile.unverified') }}</p>
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="font-semibold text-brand-700 underline">{{ __('account.profile.resend') }}</button>
                </form>
            </div>
        @endunless

        <livewire:account.avatar-form />

        <form method="POST" action="{{ route('user-profile-information.update') }}" class="flex flex-col gap-6" novalidate>
            @csrf
            @method('PUT')

            <x-ui.card>
                <x-slot:header>{{ __('account.profile.personal') }}</x-slot:header>
                <div class="flex flex-col gap-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="first_name" :label="__('auth.fields.first_name')" :value="old('first_name', $user->first_name)" autocomplete="given-name" required />
                        <x-ui.input name="last_name" :label="__('auth.fields.last_name')" :value="old('last_name', $user->last_name)" autocomplete="family-name" required />
                    </div>
                    <x-ui.input name="email" type="email" :label="__('auth.fields.email')" :hint="__('account.profile.email_hint')" :value="old('email', $user->email)" autocomplete="email" required />
                    <x-ui.input name="phone" type="tel" :label="__('auth.fields.phone')" :hint="__('auth.fields.phone_hint')"
                                :value="old('phone', \App\Support\Phone::formatInternational($user->phone) ?? $user->phone)" placeholder="+39 333 123 4567" autocomplete="tel" inputmode="tel" />
                </div>
            </x-ui.card>

            <x-ui.card>
                <x-slot:header>{{ __('account.profile.preferences') }}</x-slot:header>
                <div class="flex flex-col gap-4">
                    <input type="hidden" name="notify_reminders" value="0">
                    @include('auth.partials.checkbox', ['name' => 'notify_reminders', 'label' => __('account.profile.notify_reminders'), 'checked' => (bool) $reminders])
                    <input type="hidden" name="notify_rating_invitations" value="0">
                    @include('auth.partials.checkbox', ['name' => 'notify_rating_invitations', 'label' => __('account.profile.notify_rating_invitations'), 'checked' => (bool) $ratingMails])
                    <input type="hidden" name="marketing" value="0">
                    @include('auth.partials.checkbox', ['name' => 'marketing', 'label' => __('account.profile.marketing'), 'checked' => (bool) $marketing])
                    <p class="text-sm text-stone-600">{{ __('account.profile.marketing_hint') }}</p>
                </div>
            </x-ui.card>

            <div class="flex justify-end">
                <x-ui.button type="submit">{{ __('account.profile.submit') }}</x-ui.button>
            </div>
        </form>
    </div>
</x-layouts.public>
