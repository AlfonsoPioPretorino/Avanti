{{--
    Accessible modal (Alpine; x-trap comes from the focus plugin bundled with Livewire).
    Open:  $dispatch('open-modal', 'name')  or from Livewire: $this->dispatch('open-modal', name: 'name')
    Close: $dispatch('close-modal', 'name'), ESC, backdrop click or the close button.
--}}
@props(['name', 'title' => null, 'show' => false, 'maxWidth' => 'md'])

@php
    $titleId = 'modal-'.$name.'-title';
    $width = match ($maxWidth) {
        'sm' => 'sm:max-w-sm',
        'lg' => 'sm:max-w-lg',
        'xl' => 'sm:max-w-xl',
        '2xl' => 'sm:max-w-2xl',
        default => 'sm:max-w-md',
    };
@endphp

<div x-data="{ open: @js((bool) $show), name: @js($name), matches(d) { return d === this.name || d?.name === this.name } }"
     x-on:open-modal.window="if (matches($event.detail)) open = true"
     x-on:close-modal.window="if (matches($event.detail)) open = false"
     x-on:keydown.escape.window="open = false"
     x-bind:data-modal-open="open ? 'true' : null"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-40 flex items-end justify-center p-0 sm:items-center sm:p-4"
     {{ $attributes }}>
    <div x-show="open" x-transition.opacity class="fixed inset-0 bg-ink/50" x-on:click="open = false" aria-hidden="true"></div>

    <div x-show="open"
         x-trap.inert.noscroll="open"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         role="dialog"
         aria-modal="true"
         @if ($title) aria-labelledby="{{ $titleId }}" @endif
         class="relative max-h-[calc(100dvh-1rem)] w-full overflow-y-auto {{ $width }} rounded-t-2xl bg-white shadow-xl sm:max-h-[calc(100dvh-2rem)] sm:rounded-2xl">
        <div class="flex items-start justify-between gap-4 px-5 pt-5 sm:px-6">
            @if ($title)
                <h2 id="{{ $titleId }}" class="text-lg font-semibold text-ink">{{ $title }}</h2>
            @endif
            <button type="button"
                    x-on:click="open = false"
                    class="-my-2.5 -mr-2.5 ml-auto inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-stone-600 hover:bg-stone-100 hover:text-ink"
                    aria-label="{{ __('ui.close') }}">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <path d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>
        </div>

        <div class="px-5 py-4 text-stone-700 sm:px-6">{{ $slot }}</div>

        @isset($footer)
            <div {{ $footer->attributes->class('flex flex-col-reverse gap-2 px-5 pb-5 sm:flex-row sm:justify-end sm:px-6') }}>{{ $footer }}</div>
        @endisset
    </div>
</div>
