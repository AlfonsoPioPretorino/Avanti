{{--
    Empty state for lists, tables and grids without data: optional icon, a short title, a hint (default slot)
    and an optional next action (`action` slot, usually an x-ui.button).
    Usage:
      <x-ui.empty-state icon="calendar" :title="__('...')">
          {{ __('...') }}
          <x-slot:action><x-ui.button :href="...">{{ __('...') }}</x-ui.button></x-slot:action>
      </x-ui.empty-state>
    `compact` drops the default padding (inside padded cards, or pass your own padding classes). The title is a <p>, so headings
    order is never broken; wrap the component in a heading-labelled section when it needs one.
--}}
@props(['title' => null, 'icon' => null, 'compact' => false])

@php
    $paths = [
        'search' => 'M11 18a7 7 0 100-14 7 7 0 000 14zM20 20l-3.5-3.5',
        'calendar' => 'M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2zM3 10h18M8 3v4M16 3v4',
        'clock' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
        'star' => 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z',
        'heart' => 'M12 20.5s-7.5-4.6-9.3-9.2C1.4 8 3.6 4.5 7.1 4.5c2 0 3.6 1.1 4.9 2.9 1.3-1.8 2.9-2.9 4.9-2.9 3.5 0 5.7 3.5 4.4 6.8-1.8 4.6-9.3 9.2-9.3 9.2z',
        'users' => 'M9 11.5a3.5 3.5 0 100-7 3.5 3.5 0 000 7zM2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 010 7M18 14.5c2 .7 3.5 2.6 3.5 5.5',
        'list' => 'M4 6h16M4 12h16M4 18h10',
        'photo' => 'M4 5h16a1 1 0 011 1v12a1 1 0 01-1 1H4a1 1 0 01-1-1V6a1 1 0 011-1zM3 16l5-5 4 4 3-3 6 6M15.5 9.5a1.5 1.5 0 100-3 1.5 1.5 0 000 3z',
    ];
@endphp

<div data-empty-state {{ $attributes->class([
    'flex flex-col items-center gap-2 text-center',
    'px-5 py-8 sm:px-6' => ! $compact,
]) }}>
    @if ($icon && isset($paths[$icon]))
        <span class="mb-1 flex size-12 items-center justify-center rounded-full bg-stone-100 text-stone-600" aria-hidden="true">
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="{{ $paths[$icon] }}" />
            </svg>
        </span>
    @endif

    @if ($title)
        <p class="font-semibold text-ink">{{ $title }}</p>
    @endif

    @if ($slot->isNotEmpty())
        <div class="max-w-md text-sm text-stone-600">{{ $slot }}</div>
    @endif

    @isset($action)
        <div {{ $action->attributes->class('mt-2 flex flex-wrap justify-center gap-2') }}>{{ $action }}</div>
    @endisset
</div>
