{{-- Sub-navigation between opening hours and closures. --}}
<nav aria-label="{{ __('hours.tabs.opening') }}" class="mb-6 flex gap-2 border-b border-stone-200">
    @foreach (['shop.hours.index' => __('hours.tabs.opening'), 'shop.closures.index' => __('hours.tabs.closures')] as $tabRoute => $tabLabel)
        <a href="{{ route($tabRoute, ['shop' => $shop]) }}" wire:navigate
           @if (request()->routeIs($tabRoute)) aria-current="page" @endif
           @class([
               '-mb-px border-b-2 px-3 py-2 text-sm font-semibold',
               'border-brand-700 text-brand-700' => request()->routeIs($tabRoute),
               'border-transparent text-stone-600 hover:text-ink' => ! request()->routeIs($tabRoute),
           ])>
            {{ $tabLabel }}
        </a>
    @endforeach
</nav>
