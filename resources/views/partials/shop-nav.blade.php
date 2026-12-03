{{-- Shop dashboard navigation. Items appear only once their route exists, so areas can ship independently. --}}
@php
    $items = [
        ['route' => 'shop.dashboard', 'match' => 'shop.dashboard', 'icon' => 'home', 'label' => __('ui.nav.dashboard')],
        ['route' => 'shop.calendar.index', 'match' => 'shop.calendar.*', 'icon' => 'calendar', 'label' => __('ui.nav.calendar')],
        ['route' => 'shop.customers.index', 'match' => 'shop.customers.*', 'icon' => 'users', 'label' => __('ui.nav.customers')],
        ['route' => 'shop.services.index', 'match' => 'shop.services.*', 'icon' => 'list', 'label' => __('ui.nav.services')],
        ['route' => 'shop.staff.index', 'match' => 'shop.staff.*', 'icon' => 'badge', 'label' => __('ui.nav.staff')],
        ['route' => 'shop.hours.index', 'match' => ['shop.hours.*', 'shop.closures.*'], 'icon' => 'clock', 'label' => __('ui.nav.hours')],
        ['route' => 'shop.settings.profile', 'match' => ['shop.settings.*', 'shop.qr.*'], 'icon' => 'settings', 'label' => __('ui.nav.settings')],
    ];
@endphp
@php($inShop = app(\App\Domain\Tenancy\CurrentShop::class)->has())
@foreach ($items as $item)
    {{-- Outside a shop context (e.g. the /_ui showcase) items render as inert links. --}}
    @if (! $inShop || Route::has($item['route']))
        <x-ui.nav-item :href="$inShop ? route($item['route']) : '#'" :icon="$item['icon']" :active="request()->routeIs(...(array) $item['match'])">
            {{ $item['label'] }}
        </x-ui.nav-item>
    @endif
@endforeach
