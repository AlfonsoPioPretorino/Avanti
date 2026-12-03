{{--
    Button. Renders <a> when href is given, <button> otherwise.
    Loading: pass :loading="true", or rely on Livewire 4's automatic data-loading attribute.
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'disabled' => false,
    'loading' => false,
])

@php
    $classes = [
        'group/button relative inline-flex items-center justify-center gap-2 rounded-xl font-semibold whitespace-nowrap',
        'transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700',
        'disabled:cursor-not-allowed disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50',
        'data-loading:pointer-events-none data-loading:opacity-75',
        match ($variant) {
            'secondary' => 'bg-white text-ink ring-1 ring-stone-300 ring-inset hover:bg-stone-50',
            'ghost' => 'text-brand-700 hover:bg-brand-50',
            'danger' => 'bg-red-700 text-white hover:bg-red-800',
            default => 'bg-accent text-white shadow-sm hover:brightness-90',
        },
        // Touch targets: at least 44px tall on phones (sm shrinks back to 36px from the sm breakpoint).
        match ($size) {
            'sm' => 'min-h-11 px-3 py-1.5 text-sm sm:min-h-9',
            'lg' => 'min-h-12 px-6 py-3 text-base',
            default => 'min-h-11 px-4 py-2.5 text-sm',
        },
    ];
@endphp

@if ($href !== null)
    <a @if ($disabled) aria-disabled="true" role="link" @else href="{{ $href }}" @endif
       @if ($loading) aria-busy="true" @endif
       {{ $attributes->class($classes) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}"
            @disabled($disabled || $loading)
            @if ($loading) aria-busy="true" @endif
            {{ $attributes->class($classes) }}>
        <svg @class([
                'size-4 animate-spin',
                'hidden group-data-loading/button:inline' => ! $loading,
             ])
             viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3" />
            <path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
        </svg>
        @if ($loading)
            <span class="sr-only">{{ __('ui.loading') }}</span>
        @endif
        {{ $slot }}
    </button>
@endif
