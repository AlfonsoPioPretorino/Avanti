{{-- Screenshot of a pilot feedback report, served by the admin-only route (never a public URL). --}}
@php
    /** @var \App\Models\FeedbackReport $report */
    $report = $getRecord();
@endphp
<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    @if (filled($report->screenshot_path))
        @php($url = route('admin.feedback.screenshot', $report))
        <a href="{{ $url }}" target="_blank" rel="noopener">
            <img src="{{ $url }}" alt="{{ __('admin.feedback.screenshot_alt') }}" loading="lazy"
                 style="max-width: 100%; max-height: 32rem; border-radius: 0.5rem; border: 1px solid var(--gray-200);">
        </a>
    @else
        <p style="color: var(--gray-500);">{{ __('admin.feedback.no_screenshot') }}</p>
    @endif
</x-dynamic-component>
