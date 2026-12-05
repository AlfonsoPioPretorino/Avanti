{{--
    Compact rating line for cards and the shop header (docs/09-RATINGS.md §4): stars + "4,6 (128)" from 3 ratings,
    else "Nuovo su Avanti". Data: $summary (App\Domain\Ratings\RatingSummary), optional $href.
--}}
@php($tag = isset($href) ? 'a' : 'p')
<{{ $tag }} @isset($href) href="{{ $href }}" @endisset
    @class(['inline-flex items-center gap-1.5 text-sm', 'relative z-10 underline-offset-2 hover:underline' => isset($href)])
    data-rating-line>
    @if ($summary->showsAverage())
        <x-ui.stars :value="$summary->roundedStars()" size="sm" />
        <span class="font-semibold text-ink" aria-hidden="true">{{ $summary->averageLabel() }}</span>
        <span class="text-stone-600" aria-hidden="true">({{ number_format($summary->count, 0, ',', '.') }})</span>
        <span class="sr-only">{{ $summary->accessibleLabel() }}</span>
    @else
        <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">{{ __('ratings.summary.new') }}</span>
    @endif
</{{ $tag }}>
