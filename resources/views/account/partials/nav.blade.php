@php
    $accountNav = [
        'account.profile' => ['account.profile', __('auth.nav.profile')],
        'account.password' => ['account.password', __('auth.nav.password')],
        'account.appointments.index' => ['account.appointments.*', __('appointments.nav')],
        'account.favourites' => ['account.favourites', __('account.nav.favourites')],
        'account.ratings' => ['account.ratings', __('ratings.account.title')],
        'account.privacy' => ['account.privacy', __('account.nav.privacy')],
    ];
@endphp
<nav aria-label="{{ __('auth.nav.account') }}" class="flex flex-wrap gap-2">
    @foreach ($accountNav as $navRoute => [$navPattern, $navLabel])
        <x-ui.button :href="route($navRoute)" size="sm" :variant="request()->routeIs($navPattern) ? 'secondary' : 'ghost'"
                     :aria-current="request()->routeIs($navPattern) ? 'page' : null">{{ $navLabel }}</x-ui.button>
    @endforeach
</nav>
