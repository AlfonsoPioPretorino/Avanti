{{-- Server and browser trails of a pilot feedback report as one timeline (docs/10-PILOT-FEEDBACK.md §7). --}}
@php
    /** @var \App\Models\FeedbackReport $report */
    $report = $getRecord();
    $rows = $report->include_trail
        ? \App\Filament\Resources\FeedbackReports\Support\TrailTimeline::build($report->server_trail, $report->browser_trail)
        : [];
    $cell = 'padding: 0.375rem 0.75rem; vertical-align: top; text-align: start;';
@endphp
<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    @if (! $report->include_trail)
        <p style="color: var(--gray-500);">{{ __('admin.feedback.no_trail') }}</p>
    @elseif ($rows === [])
        <p style="color: var(--gray-500);">{{ __('admin.feedback.empty_trail') }}</p>
    @else
        <div style="overflow-x: auto;">
            <table style="width: 100%; font-size: 0.875rem; border-collapse: collapse;" data-feedback-trail>
                <thead>
                    <tr style="border-bottom: 1px solid var(--gray-200); color: var(--gray-500);">
                        <th style="{{ $cell }}">{{ __('admin.feedback.trail.time') }}</th>
                        <th style="{{ $cell }}">{{ __('admin.feedback.trail.source') }}</th>
                        <th style="{{ $cell }}">{{ __('admin.feedback.trail.event') }}</th>
                        <th style="{{ $cell }}">{{ __('admin.feedback.trail.request_id') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr style="border-bottom: 1px solid var(--gray-100); {{ $row['is_problem'] ? 'color: var(--danger-600);' : '' }}">
                            <td style="{{ $cell }} white-space: nowrap; font-variant-numeric: tabular-nums;">{{ $row['time'] }}</td>
                            <td style="{{ $cell }} white-space: nowrap;">{{ $row['source_label'] }}</td>
                            <td style="{{ $cell }} word-break: break-word;">
                                {{ $row['description'] }}
                                @if ($row['count'] > 1)
                                    <strong>×{{ $row['count'] }}</strong>
                                @endif
                            </td>
                            <td style="{{ $cell }} font-family: ui-monospace, monospace; white-space: nowrap;">{{ $row['request_id'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-dynamic-component>
