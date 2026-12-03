{{-- Settings sub-navigation shared by every settings page and the QR page. Owner-only tabs are hidden from staff. --}}
@php
    $tabs = [
        ['route' => 'shop.settings.profile', 'label' => __('settings.tabs.profile'), 'owner' => true],
        ['route' => 'shop.settings.business', 'label' => __('settings.tabs.business'), 'owner' => true],
        ['route' => 'shop.settings.social', 'label' => __('settings.tabs.social'), 'owner' => true],
        ['route' => 'shop.settings.booking', 'label' => __('settings.tabs.booking'), 'owner' => true],
        ['route' => 'shop.settings.branding', 'label' => __('settings.tabs.branding'), 'owner' => true],
        ['route' => 'shop.qr.index', 'label' => __('settings.tabs.qr'), 'owner' => false],
    ];
    $canManage = auth()->user()?->can('update', $shop) ?? false;
@endphp

<div class="mb-6">
    <h1 class="text-2xl font-bold text-ink">{{ __('settings.title') }}</h1>

    <nav aria-label="{{ __('settings.tabs.label') }}" class="-mx-4 mt-4 overflow-x-auto border-b border-stone-200 px-4 sm:mx-0 sm:px-0">
        <ul class="flex gap-1 whitespace-nowrap">
            @foreach ($tabs as $tab)
                @continue($tab['owner'] && ! $canManage)
                @php($active = request()->routeIs($tab['route']) || ($current ?? null) === $tab['route'])
                <li>
                    <a href="{{ route($tab['route'], ['shop' => $shop]) }}"
                       wire:navigate
                       @if ($active) aria-current="page" @endif
                       @class([
                           '-mb-px inline-flex border-b-2 px-3 py-2.5 text-sm font-medium',
                           'border-brand-700 text-brand-700' => $active,
                           'border-transparent text-stone-600 hover:border-stone-300 hover:text-ink' => ! $active,
                       ])>
                        {{ $tab['label'] }}
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
</div>
