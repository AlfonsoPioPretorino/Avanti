{{-- Customer rows of the statistics page (AnalyticsReport CustomerRow): name (link to the customer page), visits, value, last visit. --}}
<div class="overflow-x-auto" role="region" tabindex="0" aria-label="{{ __('ui.scrollable_table', ['label' => $caption]) }}">
    <table class="min-w-full divide-y divide-stone-200 text-sm">
        <caption class="sr-only">{{ $caption }}</caption>
        <thead class="bg-stone-50 text-left text-xs font-semibold tracking-wide text-stone-600 uppercase">
            <tr>
                <th scope="col" class="px-5 py-3 sm:px-6">{{ __('analytics.top.customer') }}</th>
                <th scope="col" class="px-3 py-3 text-right">{{ __('analytics.top.visits') }}</th>
                <th scope="col" class="px-3 py-3 text-right">{{ __('analytics.top.spent') }}</th>
                <th scope="col" class="px-5 py-3 sm:px-6">{{ __('analytics.top.last_visit') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-stone-200">
            @foreach ($rows as $row)
                <tr wire:key="{{ \Illuminate\Support\Str::slug($caption) }}-{{ $row['ulid'] }}" data-customer="{{ $row['ulid'] }}">
                    <td class="px-5 py-3 sm:px-6">
                        @if ($row['deleted'])
                            <span class="text-stone-600 italic">{{ __('analytics.top.deleted') }}</span>
                        @else
                            <a href="{{ route('shop.customers.show', ['shop' => $shop, 'customer' => $row['ulid']]) }}"
                               class="font-medium text-ink hover:text-brand-700 hover:underline"
                               aria-label="{{ __('analytics.lapsed.open', ['name' => $row['name']]) }}">{{ $row['name'] }}</a>
                        @endif
                    </td>
                    <td class="px-3 py-3 text-right tabular-nums">{{ $row['visits'] }}</td>
                    <td class="px-3 py-3 text-right whitespace-nowrap tabular-nums">{{ \App\Support\Money::format($row['revenue_cents']) }}</td>
                    <td class="px-5 py-3 whitespace-nowrap tabular-nums sm:px-6">
                        <time datetime="{{ $row['last_visit_at']->toIso8601String() }}">{{ \App\Support\DateFormat::date($row['last_visit_at'], $shop->timezone) }}</time>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
