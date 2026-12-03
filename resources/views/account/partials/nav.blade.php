<nav aria-label="{{ __('auth.nav.account') }}" class="flex flex-wrap gap-2">
    <x-ui.button :href="route('account.profile')" size="sm" :variant="request()->routeIs('account.profile') ? 'secondary' : 'ghost'"
                 :aria-current="request()->routeIs('account.profile') ? 'page' : null">{{ __('auth.nav.profile') }}</x-ui.button>
    <x-ui.button :href="route('account.password')" size="sm" :variant="request()->routeIs('account.password') ? 'secondary' : 'ghost'"
                 :aria-current="request()->routeIs('account.password') ? 'page' : null">{{ __('auth.nav.password') }}</x-ui.button>

    {{-- My appointments (booking area) --}}
    <x-ui.button :href="route('account.appointments.index')" size="sm" :variant="request()->routeIs('account.appointments.*') ? 'secondary' : 'ghost'"
                 :aria-current="request()->routeIs('account.appointments.*') ? 'page' : null">{{ __('appointments.nav') }}</x-ui.button>
</nav>
{{-- Favourites and GDPR pages (Phase 4): kept as a separate block. --}}
<nav aria-label="{{ __('account.nav.label') }}" class="-mt-4 flex flex-wrap gap-2">
    @foreach (['account.favourites' => __('account.nav.favourites'), 'account.privacy' => __('account.nav.privacy')] as $navRoute => $navLabel)
        <x-ui.button :href="route($navRoute)" size="sm" :variant="request()->routeIs($navRoute) ? 'secondary' : 'ghost'"
                     :aria-current="request()->routeIs($navRoute) ? 'page' : null">{{ $navLabel }}</x-ui.button>
    @endforeach
</nav>
