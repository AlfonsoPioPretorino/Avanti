{{--
    Badge. Either a generic variant (neutral|brand|success|warning|danger) or an appointment status
    (pending|confirmed|completed|cancelled|no_show; a backed enum is accepted). Status badges default to the translated label.
--}}
@props(['variant' => 'neutral', 'status' => null])

@php
    $status = $status instanceof \BackedEnum ? $status->value : $status;
    $variant = match ($status) {
        'pending' => 'warning',
        'confirmed' => 'brand',
        'completed' => 'success',
        'cancelled' => 'cancelled',
        'no_show' => 'danger',
        default => $variant,
    };
@endphp

<span {{ $attributes->class([
    'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset',
    match ($variant) {
        'brand' => 'bg-brand-50 text-brand-700 ring-brand-700/20',
        'success' => 'bg-emerald-50 text-emerald-800 ring-emerald-600/20',
        'warning' => 'bg-amber-50 text-amber-800 ring-amber-600/30',
        'danger' => 'bg-red-50 text-red-700 ring-red-600/20',
        'cancelled' => 'bg-stone-100 text-stone-600 ring-stone-500/20 line-through',
        default => 'bg-stone-100 text-stone-700 ring-stone-500/20',
    },
]) }}>
    {{ $slot->isEmpty() && $status ? __('ui.status.'.$status) : $slot }}
</span>
