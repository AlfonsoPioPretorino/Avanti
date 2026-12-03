{{-- Card: white, rounded-2xl. Optional named slots: header, footer. --}}
@props(['padding' => true])

<div {{ $attributes->class('overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-stone-200') }}>
    @isset($header)
        <div {{ $header->attributes->class('border-b border-stone-200 px-5 py-4 font-semibold sm:px-6') }}>{{ $header }}</div>
    @endisset

    <div @class(['px-5 py-5 sm:px-6' => $padding])>{{ $slot }}</div>

    @isset($footer)
        <div {{ $footer->attributes->class('border-t border-stone-200 bg-stone-50 px-5 py-3 sm:px-6') }}>{{ $footer }}</div>
    @endisset
</div>
