{{-- "Statistiche" (App\Livewire\Shop\Analytics\AnalyticsPage). Charts are plain CSS bars with the numbers as text. --}}
@php
    $timezone = $shop->timezone;
    $summary = $report->summary;
    $decimal = fn (float $value): string => number_format($value, 1, ',', '.');
    $rangeArgs = ['from' => \App\Support\DateFormat::date($resolvedPeriod->fromDate(), $timezone), 'to' => \App\Support\DateFormat::date($resolvedPeriod->toDate(), $timezone)];
    $weekdayNames = \App\Support\DateFormat::weekdaysShort();
    $maxWeekday = max(1, ...array_values($report->weekdays));
    $activeHours = $report->activeHours();
    $maxHour = max(1, ...array_values($activeHours ?: [0]));
    $maxService = max(1, ...array_map(fn (array $service): int => $service['visits'], $report->services ?: [['visits' => 0]]));
@endphp

<div class="mx-auto flex max-w-5xl flex-col gap-6">
    <div>
        <h1 class="text-2xl font-bold text-ink">{{ __('analytics.title') }}</h1>
        <p class="mt-1 text-sm text-stone-600">{{ __('analytics.intro') }}</p>
    </div>

    {{-- Filters --}}
    <div class="flex flex-wrap items-start gap-x-6 gap-y-3">
        <div class="w-full sm:w-56">
            <x-ui.select wire:model.live="period" :label="__('analytics.period.label')" :options="$periods" />
        </div>
        @if ($period === \App\Domain\Analytics\AnalyticsPeriod::CUSTOM)
            <div class="w-full sm:w-44">
                <x-ui.input type="date" wire:model.live.debounce.500ms="from" :label="__('analytics.period.from')" :max="$today" />
            </div>
            <div class="w-full sm:w-44">
                <x-ui.input type="date" wire:model.live.debounce.500ms="to" :label="__('analytics.period.to')" :max="$today" />
            </div>
        @endif
        <div class="w-full sm:w-56">
            <x-ui.select wire:model.live="member" :label="__('analytics.member.label')">
                <option value="">{{ __('analytics.member.all') }}</option>
                @foreach ($members as $option)
                    <option value="{{ $option->id }}" wire:key="member-option-{{ $option->id }}">
                        {{ $option->is_active ? $option->display_name : __('analytics.member.inactive', ['name' => $option->display_name]) }}
                    </option>
                @endforeach
            </x-ui.select>
        </div>
    </div>

    <div>
        <p class="text-sm font-medium text-ink" data-test="analytics-range">
            {{ $memberName ? __('analytics.range_member', $rangeArgs + ['member' => $memberName]) : __('analytics.range', $rangeArgs) }}
        </p>
        @error('customPeriod')
            <p class="mt-1 text-sm text-red-700" role="alert">{{ $message }} {{ __('analytics.period.fallback') }}</p>
        @enderror
        <p class="mt-1 text-xs text-stone-600">{{ __('analytics.cache_note') }}</p>
    </div>

    @if ($report->isEmpty())
        <x-ui.card :padding="false">
            <x-ui.empty-state icon="calendar" :title="__('analytics.empty.title')">
                {{ $memberName ? __('analytics.empty.member_hint') : __('analytics.empty.hint') }}
                <x-slot:action>
                    <x-ui.button variant="secondary" :href="route('shop.calendar.index', ['shop' => $shop])">{{ __('analytics.empty.calendar') }}</x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        {{-- KPI tiles --}}
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="analytics-kpis">
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
                <dt class="text-sm font-medium text-stone-600">{{ __('analytics.kpi.visits') }}</dt>
                <dd class="mt-1 text-2xl font-bold text-ink tabular-nums">{{ $summary['visits'] }}</dd>
                <dd class="mt-1 text-xs text-stone-600">{{ __('analytics.kpi.visits_hint') }}</dd>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
                <dt class="text-sm font-medium text-stone-600">{{ __('analytics.kpi.revenue') }}</dt>
                <dd class="mt-1 text-2xl font-bold text-ink tabular-nums">{{ \App\Support\Money::format($summary['revenue_cents']) }}</dd>
                <dd class="mt-1 text-xs text-stone-600">
                    {{ __('analytics.kpi.revenue_hint') }}
                    @if ($summary['visits'] > $summary['priced_visits'])
                        · {{ trans_choice('analytics.kpi.unpriced_hint', $summary['visits'] - $summary['priced_visits']) }}
                    @endif
                </dd>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
                <dt class="text-sm font-medium text-stone-600">{{ __('analytics.kpi.average_ticket') }}</dt>
                <dd class="mt-1 text-2xl font-bold text-ink tabular-nums">
                    {{ $summary['average_ticket_cents'] !== null ? \App\Support\Money::format($summary['average_ticket_cents']) : __('analytics.kpi.not_available') }}
                </dd>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
                <dt class="text-sm font-medium text-stone-600">{{ __('analytics.kpi.customers') }}</dt>
                <dd class="mt-1 text-2xl font-bold text-ink tabular-nums">{{ $summary['customers'] }}</dd>
                <dd class="mt-1 text-xs text-stone-600">{{ __('analytics.kpi.new_returning', ['new' => $summary['new_customers'], 'returning' => $summary['returning_customers']]) }}</dd>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
                <dt class="text-sm font-medium text-stone-600">{{ __('analytics.kpi.frequency') }}</dt>
                <dd class="mt-1 text-2xl font-bold text-ink tabular-nums">
                    {{ $summary['visits_per_customer'] !== null ? __('analytics.kpi.visits_per_customer', ['value' => $decimal($summary['visits_per_customer'])]) : __('analytics.kpi.not_available') }}
                </dd>
                <dd class="mt-1 text-xs text-stone-600">
                    @if ($summary['average_interval_days'] !== null)
                        {{ trans_choice('analytics.kpi.interval', max(1, (int) round($summary['average_interval_days'])), ['days' => max(1, (int) round($summary['average_interval_days']))]) }}
                    @else
                        {{ __('analytics.kpi.interval_none') }}
                    @endif
                </dd>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200">
                <dt class="text-sm font-medium text-stone-600">{{ __('analytics.kpi.no_show_rate') }}</dt>
                <dd class="mt-1 text-2xl font-bold text-ink tabular-nums">
                    {{ $summary['no_show_rate'] !== null ? $decimal($summary['no_show_rate'] * 100).'%' : __('analytics.kpi.not_available') }}
                </dd>
                <dd class="mt-1 text-xs text-stone-600">
                    {{ trans_choice('analytics.kpi.no_show_detail', $summary['no_shows'], ['total' => $summary['visits'] + $summary['no_shows']]) }}
                </dd>
            </div>
        </dl>

        {{-- Top customers --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            @foreach ([['rows' => $report->topByVisits, 'title' => 'analytics.top.by_visits', 'hint' => 'analytics.top.by_visits_hint', 'test' => 'top-visits'], ['rows' => $report->topByValue, 'title' => 'analytics.top.by_value', 'hint' => 'analytics.top.by_value_hint', 'test' => 'top-value']] as $list)
                <section aria-labelledby="{{ $list['test'] }}-title" data-test="{{ $list['test'] }}">
                    <x-ui.card :padding="false">
                        <x-slot:header>
                            <h2 id="{{ $list['test'] }}-title">{{ __($list['title']) }}</h2>
                            <p class="mt-0.5 text-sm font-normal text-stone-600">{{ __($list['hint']) }}</p>
                        </x-slot:header>
                        @if ($list['rows'] === [])
                            <x-ui.empty-state icon="users" :title="__('analytics.top.empty')" />
                        @else
                            @include('livewire.shop.analytics.partials.customer-table', ['rows' => $list['rows'], 'caption' => __($list['title'])])
                        @endif
                    </x-ui.card>
                </section>
            @endforeach
        </div>

        {{-- Busiest days and hours --}}
        <section aria-labelledby="busiest-title" data-test="busiest">
            <x-ui.card>
                <x-slot:header>
                    <h2 id="busiest-title">{{ __('analytics.busiest.title') }}</h2>
                    <p class="mt-0.5 text-sm font-normal text-stone-600">{{ __('analytics.busiest.hint') }}</p>
                </x-slot:header>
                @if ($activeHours === [])
                    <x-ui.empty-state icon="clock" compact :title="__('analytics.busiest.empty')" />
                @else
                    <div class="grid grid-cols-1 gap-8 md:grid-cols-2">
                        <div>
                            <h3 class="mb-3 text-sm font-semibold text-ink">{{ __('analytics.busiest.days') }}</h3>
                            @include('livewire.shop.analytics.partials.bars', [
                                'bars' => collect($report->weekdays)->map(fn (int $count, int $day): array => ['label' => $weekdayNames[$day], 'count' => $count])->values()->all(),
                                'max' => $maxWeekday,
                                'test' => 'weekday',
                            ])
                        </div>
                        <div>
                            <h3 class="mb-3 text-sm font-semibold text-ink">{{ __('analytics.busiest.hours') }}</h3>
                            @include('livewire.shop.analytics.partials.bars', [
                                'bars' => collect($activeHours)->map(fn (int $count, int $hour): array => ['label' => sprintf('%02d:00', $hour), 'count' => $count])->values()->all(),
                                'max' => $maxHour,
                                'test' => 'hour',
                            ])
                        </div>
                    </div>
                @endif
            </x-ui.card>
        </section>

        {{-- Services --}}
        <section aria-labelledby="services-title" data-test="services">
            <x-ui.card :padding="false">
                <x-slot:header>
                    <h2 id="services-title">{{ __('analytics.services.title') }}</h2>
                    <p class="mt-0.5 text-sm font-normal text-stone-600">{{ __('analytics.services.hint') }}</p>
                </x-slot:header>
                @if ($report->services === [])
                    <x-ui.empty-state icon="list" :title="__('analytics.services.empty')" />
                @else
                    <div class="overflow-x-auto" role="region" tabindex="0" aria-label="{{ __('ui.scrollable_table', ['label' => __('analytics.services.title')]) }}">
                        <table class="min-w-full divide-y divide-stone-200 text-sm">
                            <caption class="sr-only">{{ __('analytics.services.title') }}</caption>
                            <thead class="bg-stone-50 text-left text-xs font-semibold tracking-wide text-stone-600 uppercase">
                                <tr>
                                    <th scope="col" class="px-5 py-3 sm:px-6">{{ __('analytics.services.service') }}</th>
                                    <th scope="col" class="px-3 py-3 text-right">{{ __('analytics.services.visits') }}</th>
                                    <th scope="col" class="px-5 py-3 text-right sm:px-6">{{ __('analytics.services.revenue') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-200">
                                @foreach ($report->services as $service)
                                    <tr wire:key="service-{{ $loop->index }}">
                                        <td class="px-5 py-3 sm:px-6">
                                            <span class="font-medium text-ink">{{ $service['name'] }}</span>
                                            <span class="mt-1 block h-1.5 rounded-full bg-stone-100" aria-hidden="true">
                                                <span class="block h-1.5 rounded-full bg-brand-700" style="width: {{ round($service['visits'] / $maxService * 100, 1) }}%"></span>
                                            </span>
                                        </td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ $service['visits'] }}</td>
                                        <td class="px-5 py-3 text-right whitespace-nowrap tabular-nums sm:px-6">{{ \App\Support\Money::format($service['revenue_cents']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
        </section>
    @endif

    {{-- Lapsed customers: shop-wide, independent of the period and the member. --}}
    <section aria-labelledby="lapsed-title" data-test="lapsed">
        <x-ui.card :padding="false">
            <x-slot:header class="flex flex-wrap items-end justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 id="lapsed-title">
                        {{ __('analytics.lapsed.title') }}
                        @if ($report->lapsedTotal > 0)
                            <x-ui.badge variant="warning" class="ml-1 align-middle">{{ trans_choice('analytics.lapsed.total', $report->lapsedTotal) }}</x-ui.badge>
                        @endif
                    </h2>
                    <p class="mt-0.5 text-sm font-normal text-stone-600">{{ __('analytics.lapsed.hint', ['days' => $report->lapsedThresholdDays]) }}</p>
                </div>
                <div class="w-full font-normal sm:w-48">
                    <x-ui.select wire:model.live="lapsedDays" :label="__('analytics.lapsed.threshold')" :options="$thresholds" />
                </div>
            </x-slot:header>
            @if ($report->lapsed === [])
                <x-ui.empty-state icon="heart" :title="__('analytics.lapsed.empty')">
                    {{ __('analytics.lapsed.empty_hint', ['days' => $report->lapsedThresholdDays]) }}
                </x-ui.empty-state>
            @else
                @include('livewire.shop.analytics.partials.customer-table', ['rows' => $report->lapsed, 'caption' => __('analytics.lapsed.title')])
                @if ($report->lapsedTotal > count($report->lapsed))
                    <p class="border-t border-stone-200 px-5 py-3 text-sm text-stone-600 sm:px-6">{{ __('analytics.lapsed.more', ['shown' => count($report->lapsed)]) }}</p>
                @endif
            @endif
        </x-ui.card>
    </section>
</div>
