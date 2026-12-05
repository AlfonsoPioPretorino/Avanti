{{-- Shop dashboard navigation. Items appear only once their route exists, so areas can ship independently. --}}
@php
    $currentShop = app(\App\Domain\Tenancy\CurrentShop::class)->get();
    $canManageShop = $currentShop !== null && (auth()->user()?->can('update', $currentShop) ?? false);
    $items = [
        ['route' => 'shop.dashboard', 'match' => 'shop.dashboard', 'icon' => 'home', 'label' => __('ui.nav.dashboard')],
        ['route' => 'shop.calendar.index', 'match' => 'shop.calendar.*', 'icon' => 'calendar', 'label' => __('ui.nav.calendar')],
        // Requests waiting for confirmation, with their count as a badge (kept in step by `pending-requests-count`).
        ['route' => 'shop.requests.index', 'match' => 'shop.requests.*', 'icon' => 'inbox', 'label' => __('ui.nav.requests'), 'count' => $pendingCount ?? 0, 'countLabel' => 'calendar.pending.nav_badge', 'countEvent' => 'pending-requests-count'],
        ['route' => 'shop.customers.index', 'match' => 'shop.customers.*', 'icon' => 'users', 'label' => __('ui.nav.customers')],
        ['route' => 'shop.services.index', 'match' => 'shop.services.*', 'icon' => 'list', 'label' => __('ui.nav.services')],
        // Inventory & sales: only for shops whose plan includes it (per-shop feature switch, see Features).
        ...($currentShop !== null && \App\Domain\Features\Features::for($currentShop)->enabled(\App\Domain\Features\Features::INVENTORY)
            ? [['route' => 'shop.inventory.index', 'match' => ['shop.inventory.*', 'shop.sales.*'], 'icon' => 'box', 'label' => __('inventory.nav')]]
            : []),
        ['route' => 'shop.staff.index', 'match' => 'shop.staff.*', 'icon' => 'badge', 'label' => __('ui.nav.staff')],
        ['route' => 'shop.hours.index', 'match' => ['shop.hours.*', 'shop.closures.*'], 'icon' => 'clock', 'label' => __('ui.nav.hours')],
        // Statistics: owners only; sidebar only (the phone bottom bar is full: owners open it from the dashboard).
        ...($canManageShop ? [['route' => 'shop.analytics.index', 'match' => 'shop.analytics.*', 'icon' => 'chart', 'label' => __('ui.nav.analytics'), 'bottom' => false]] : []),
        // Ratings: owners only, sidebar only like Statistiche (docs/09-RATINGS.md §6).
        ...($canManageShop ? [['route' => 'shop.ratings.index', 'match' => 'shop.ratings.*', 'icon' => 'star', 'label' => __('ratings.owner.nav'), 'bottom' => false]] : []),
        // Settings pages are owner-only; other members land on the QR code page (any member may use it).
        ['route' => $canManageShop ? 'shop.settings.profile' : 'shop.qr.index', 'match' => ['shop.settings.*', 'shop.qr.*'], 'icon' => 'settings', 'label' => __('ui.nav.settings')],
    ];
@endphp
@php($inShop = app(\App\Domain\Tenancy\CurrentShop::class)->has())
@foreach ($items as $item)
    {{-- Outside a shop context (e.g. the /_ui showcase) items render as inert links. --}}
    @if ((! $inShop || Route::has($item['route'])) && (($placement ?? 'sidebar') !== 'bottom' || ($item['bottom'] ?? true)))
        <x-ui.nav-item :href="$inShop ? route($item['route']) : '#'" :icon="$item['icon']" :active="request()->routeIs(...(array) $item['match'])"
                       :count="$item['count'] ?? 0" :count-label="$item['countLabel'] ?? null" :count-event="$item['countEvent'] ?? null">
            {{ $item['label'] }}
        </x-ui.nav-item>
    @endif
@endforeach
