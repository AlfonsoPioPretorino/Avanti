{{--
    Read-only stars (ratings, docs/09-RATINGS.md). `value` 0–5, half stars allowed (rounded to 0.5).
    Decorative by default: put the accessible text next to it (or pass `label` to make it an image).
    Usage: <x-ui.stars :value="4.5" size="sm" />
--}}
@props(['value' => 0, 'size' => 'md', 'label' => null])

@php
    $value = max(0, min(5, round((float) $value * 2) / 2));
    $box = match ($size) {
        'xs' => 'size-3.5',
        'sm' => 'size-4',
        'lg' => 'size-6',
        default => 'size-5',
    };
    $path = 'M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z';
    // Left half of the same star (no clip-path: no ids to collide when many ratings are on a page).
    $half = 'M12 2.5L9.1 8.6 2.5 9.4 7.4 14 6.1 20.6 12 17.3z';
@endphp

<span {{ $attributes->class('inline-flex items-center gap-0.5') }}
      @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif>
    @for ($i = 1; $i <= 5; $i++)
        @php($fill = $value >= $i ? 'full' : ($value >= $i - 0.5 ? 'half' : 'empty'))
        <svg class="{{ $box }} shrink-0" viewBox="0 0 24 24" data-star="{{ $fill }}">
            @if ($fill === 'half')
                <path d="{{ $path }}" fill="#D6D3D1" />
                <path d="{{ $half }}" fill="#D97706" />
            @else
                <path d="{{ $path }}" fill="{{ $fill === 'full' ? '#D97706' : '#D6D3D1' }}" />
            @endif
        </svg>
    @endfor
</span>
