<nav aria-label="{{ __('auth.nav.account') }}" class="flex gap-2">
    <x-ui.button :href="route('account.profile')" size="sm" :variant="request()->routeIs('account.profile') ? 'secondary' : 'ghost'"
                 :aria-current="request()->routeIs('account.profile') ? 'page' : null">{{ __('auth.nav.profile') }}</x-ui.button>
    <x-ui.button :href="route('account.password')" size="sm" :variant="request()->routeIs('account.password') ? 'secondary' : 'ghost'"
                 :aria-current="request()->routeIs('account.password') ? 'page' : null">{{ __('auth.nav.password') }}</x-ui.button>
</nav>
