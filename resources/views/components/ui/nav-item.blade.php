{{--
    Shop navigation item. Stacked icon + label in the mobile bottom nav, row in the desktop sidebar.
    Usage: <x-ui.nav-item href="..." icon="calendar" :active="request()->routeIs('shop.calendar.*')">{{ __('...') }}</x-ui.nav-item>
    `count` > 0 adds an amber badge (e.g. requests to confirm); `countLabel` is a trans_choice key with :count for
    screen readers; `countEvent` is a window event ({count}) that updates the badge without a reload.
--}}
@props(['href', 'icon' => null, 'active' => false, 'count' => 0, 'countLabel' => null, 'countEvent' => null])

@php
    $paths = [
        'home' => 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10',
        'calendar' => 'M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2zM3 10h18M8 3v4M16 3v4',
        'inbox' => 'M4 13l2.5-7.5A2 2 0 018.4 4h7.2a2 2 0 011.9 1.5L20 13M4 13v5a2 2 0 002 2h12a2 2 0 002-2v-5M4 13h4.5l1 2.5h5l1-2.5H20',
        'users' => 'M9 11.5a3.5 3.5 0 100-7 3.5 3.5 0 000 7zM2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 010 7M18 14.5c2 .7 3.5 2.6 3.5 5.5',
        'list' => 'M4 6h16M4 12h16M4 18h10',
        'box' => 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
        'clock' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
        'star' => 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z',
        'chart' => 'M4 20h16M7 16v-5M12 16V6M17 16v-8',
        'badge' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM5 21c0-3.9 3.1-6 7-6s7 2.1 7 6',
        'settings' => 'M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1M15 4v4M9 10v4M17 16v4',
    ];
@endphp

<li class="flex-1 md:flex-none">
    <a href="{{ $href }}"
       @if ($active) aria-current="page" @endif
       {{ $attributes->class([
           'relative flex flex-col items-center gap-1 rounded-lg px-2 py-2 text-xs font-medium md:flex-row md:gap-3 md:px-3 md:text-sm',
           'text-brand-700 md:bg-brand-50' => $active,
           'text-stone-600 hover:bg-stone-100 hover:text-ink' => ! $active,
       ]) }}>
        @if ($icon && isset($paths[$icon]))
            <svg class="size-6 shrink-0 md:size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="{{ $paths[$icon] }}" />
            </svg>
        @endif
        <span class="truncate">{{ $slot }}</span>
        @if ($count > 0 || $countEvent)
            @php($labels = $countLabel ? ['one' => trans_choice($countLabel, 1, ['count' => ':count']), 'many' => trans_choice($countLabel, 2, ['count' => ':count'])] : null)
            <span data-test="nav-badge"
                  @if ($countEvent)
                      x-data="{ count: {{ (int) $count }}, labels: @js($labels) }"
                      x-on:{{ $countEvent }}.window="count = Number($event.detail.count ?? ($event.detail[0]?.count ?? 0))"
                      x-show="count > 0" @if ($count === 0) style="display: none" @endif
                  @endif
                  class="absolute top-1 left-1/2 ml-1.5 inline-flex min-w-5 items-center justify-center rounded-full bg-amber-400 px-1.5 text-xs leading-5 font-bold text-ink tabular-nums md:static md:ml-auto">
                <span aria-hidden="true" @if ($countEvent) x-text="count > 99 ? '99+' : count" @endif>{{ $count > 99 ? '99+' : $count }}</span>
                <span class="sr-only" @if ($countEvent && $labels) x-text="(count === 1 ? labels.one : labels.many).replace(':count', count)" @endif>{{ $countLabel ? trans_choice($countLabel, $count, ['count' => $count]) : $count }}</span>
            </span>
        @endif
    </a>
</li>
