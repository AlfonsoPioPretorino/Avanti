{{--
    Account menu of the shop area (AccountArea): switch to the customer side or to another shop, profile,
    logout. `placement`: "sidebar" (desktop, opens upwards at the bottom of the sidebar) or "header"
    (mobile top bar, opens downwards).
--}}
@props(['placement' => 'sidebar'])

@php
    $user = auth()->user();
    $current = app(\App\Domain\Tenancy\CurrentShop::class)->get();
    $shops = $user ? \App\Domain\Account\AccountArea::shopsFor($user) : collect();
    $menuId = 'account-switcher-'.$placement;
    $initials = $user ? mb_strtoupper(mb_substr((string) $user->first_name, 0, 1).mb_substr((string) $user->last_name, 0, 1)) : '';
@endphp

@if ($user)
    <div x-data="{ open: false, close(focus) { if (! this.open) return; this.open = false; if (focus) this.$refs.toggle.focus() } }"
         x-on:keydown.escape.window="close(true)" x-on:click.outside="close(false)"
         x-on:focusout="if (! $el.contains($event.relatedTarget)) close(false)"
         {{ $attributes->class(['relative']) }}>
        <button type="button" x-ref="toggle" x-on:click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false"
                aria-controls="{{ $menuId }}" data-test="account-switcher"
                @class([
                    'flex min-h-11 items-center gap-3 rounded-xl text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700',
                    'w-full px-3 py-2 hover:bg-stone-100' => $placement === 'sidebar',
                    'px-1.5 py-1 hover:bg-stone-50' => $placement !== 'sidebar',
                ])>
            <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-ink text-sm font-semibold text-white" aria-hidden="true">{{ $initials }}</span>
            <span @class(['min-w-0 flex-1', 'sr-only' => $placement !== 'sidebar'])>
                <span class="sr-only">{{ __('auth.nav.account') }}:</span>
                <span class="block truncate text-sm font-semibold text-ink">{{ $user->first_name }} {{ $user->last_name }}</span>
                <span class="block truncate text-xs text-stone-600" aria-hidden="true">{{ __('shop.switcher.manage_or_book') }}</span>
            </span>
            <svg @class(['size-4 shrink-0 text-stone-500', 'rotate-180' => $placement === 'sidebar']) viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
        </button>

        <div id="{{ $menuId }}" x-cloak x-show="open" x-transition.opacity
             @class([
                 'absolute z-40 w-72 overflow-hidden rounded-xl bg-white py-1 shadow-lg ring-1 ring-stone-200',
                 'bottom-full left-0 mb-2' => $placement === 'sidebar',
                 'top-full right-0 mt-2' => $placement !== 'sidebar',
             ])>
            <p class="px-4 pt-2 pb-1 text-xs font-semibold tracking-wide text-stone-600 uppercase">{{ __('shop.switcher.go_to') }}</p>
            <a href="{{ route('account.switch-to-customer') }}" data-test="switch-to-customer"
               class="flex items-center gap-3 px-4 py-3 text-sm text-ink hover:bg-stone-50 sm:py-2">
                <svg class="size-5 shrink-0 text-stone-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 12a4 4 0 100-8 4 4 0 000 8zM5 21c0-3.9 3.1-6 7-6s7 2.1 7 6" /></svg>
                <span class="min-w-0">
                    <span class="block font-medium">{{ __('shop.switcher.customer_area') }}</span>
                    <span class="block text-xs text-stone-600">{{ __('shop.switcher.customer_area_hint') }}</span>
                </span>
            </a>
            @foreach ($shops as $shop)
                @php($isCurrent = $current?->is($shop) ?? false)
                <a href="{{ route('shop.dashboard', ['shop' => $shop->slug]) }}" @if ($isCurrent) aria-current="true" @endif
                   @class(['flex items-center gap-3 px-4 py-3 text-sm hover:bg-stone-50 sm:py-2', 'font-semibold text-brand-700' => $isCurrent, 'text-ink' => ! $isCurrent])>
                    <svg class="size-5 shrink-0 {{ $isCurrent ? 'text-brand-700' : 'text-stone-500' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10l1.5-5h13L20 10M4 10v9h16v-9M4 10h16M9 19v-5h6v5" /></svg>
                    <span class="min-w-0 flex-1 truncate">{{ $shop->name }}</span>
                    @if ($isCurrent)
                        <span class="text-xs font-medium text-stone-600">{{ __('shop.switcher.current') }}</span>
                    @endif
                </a>
            @endforeach
            <div class="my-1 border-t border-stone-200" role="presentation"></div>
            <a href="{{ route('account.profile') }}" class="block px-4 py-3 text-sm text-ink hover:bg-stone-50 sm:py-2">{{ __('auth.nav.profile') }}</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="block w-full px-4 py-3 text-left text-sm text-ink hover:bg-stone-50 sm:py-2">{{ __('auth.nav.logout') }}</button>
            </form>
        </div>
    </div>
@endif
