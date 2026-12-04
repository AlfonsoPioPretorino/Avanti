{{-- Shop home agenda: week counts, today's appointments, next appointment. Expects $summary (ShopDashboardSummary) and $shop. --}}
@php
    $timezone = $shop->timezone;
    $customerLabel = function (\App\Models\Appointment $appointment): string {
        $customer = $appointment->customer;

        return $customer === null || $customer->trashed() ? __('shop.dashboard.deleted_customer') : $customer->full_name;
    };
    $customerUrl = function (\App\Models\Appointment $appointment) use ($shop): ?string {
        $customer = $appointment->customer;

        return $customer === null || $customer->trashed() || ! Route::has('shop.customers.show')
            ? null
            : route('shop.customers.show', ['shop' => $shop, 'customer' => $customer]);
    };
@endphp

<section aria-labelledby="dashboard-week-title" class="flex flex-col gap-3">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="dashboard-week-title" class="text-lg font-semibold text-ink">{{ __('shop.dashboard.week.title') }}</h2>
        <p class="text-sm text-stone-600">
            {{ __('shop.dashboard.week.range', ['from' => $summary->weekStart->format('d/m/Y'), 'to' => $summary->weekEnd->format('d/m/Y')]) }}
        </p>
    </div>
    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach (['booked' => 'text-ink', 'pending' => 'text-amber-800', 'cancelled' => 'text-stone-700', 'no_show' => 'text-red-700'] as $key => $colour)
            <div class="rounded-2xl bg-white px-4 py-3 shadow-sm ring-1 ring-stone-200" data-week-count="{{ $key }}">
                <dt class="text-sm text-stone-600">{{ __('shop.dashboard.week.'.$key) }}</dt>
                <dd class="mt-1 text-2xl font-bold tabular-nums {{ $colour }}">{{ $summary->week[$key] }}</dd>
            </div>
        @endforeach
    </dl>
</section>

<div class="grid gap-6 lg:grid-cols-3">
    <x-ui.card :padding="false" class="lg:col-span-2">
        <x-slot:header>
            <h2>{{ __('shop.dashboard.today.title', ['date' => \App\Support\DateFormat::longDate($summary->day, $timezone)]) }}</h2>
        </x-slot:header>

        @if ($summary->today->isEmpty())
            <x-ui.empty-state icon="calendar" :title="__('shop.dashboard.today.empty')">
                {{ __('shop.dashboard.today.empty_hint') }}
                @if (Route::has('shop.calendar.index'))
                    <x-slot:action>
                        <x-ui.button variant="secondary" :href="route('shop.calendar.index', ['shop' => $shop])">{{ __('shop.dashboard.today.open_calendar') }}</x-ui.button>
                    </x-slot:action>
                @endif
            </x-ui.empty-state>
        @else
            <ul class="divide-y divide-stone-200">
                @foreach ($summary->today as $appointment)
                    <li wire:key="today-{{ $appointment->ulid }}" class="flex items-center gap-4 px-5 py-3 sm:px-6" data-appointment="{{ $appointment->ulid }}">
                        <time datetime="{{ $appointment->starts_at->toIso8601String() }}" class="w-12 shrink-0 font-semibold text-ink tabular-nums">
                            {{ \App\Support\DateFormat::time($appointment->starts_at, $timezone) }}
                        </time>
                        <span class="inline-block size-3 shrink-0 rounded-full" style="background-color: {{ $appointment->member?->calendar_color }}" aria-hidden="true"></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium text-ink">
                                @if ($url = $customerUrl($appointment))
                                    <a href="{{ $url }}" class="hover:underline">{{ $customerLabel($appointment) }}</a>
                                @else
                                    {{ $customerLabel($appointment) }}
                                @endif
                            </p>
                            <p class="truncate text-sm text-stone-600">
                                {{ $appointment->service_name }}
                                @if ($appointment->member)
                                    · {{ __('shop.dashboard.today.with', ['name' => $appointment->member->display_name]) }}
                                @endif
                            </p>
                        </div>
                        <x-ui.badge :status="$appointment->status->value">{{ $appointment->status->label() }}</x-ui.badge>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($summary->todayCount > $summary->today->count() && Route::has('shop.calendar.index'))
            <x-slot:footer class="flex flex-wrap items-center justify-between gap-3 text-sm text-stone-600" data-test="today-more">
                <span>{{ trans_choice('shop.dashboard.today.more', $summary->todayCount - $summary->today->count(), ['count' => $summary->todayCount - $summary->today->count()]) }}</span>
                <x-ui.button size="sm" variant="secondary" :href="route('shop.calendar.index', ['shop' => $shop, 'data' => $summary->day->format('Y-m-d')])">
                    {{ __('shop.dashboard.today.see_all', ['count' => $summary->todayCount]) }}
                </x-ui.button>
            </x-slot:footer>
        @endif
    </x-ui.card>

    <x-ui.card>
        <x-slot:header>
            <h2>{{ __('shop.dashboard.next.title') }}</h2>
        </x-slot:header>

        @if ($summary->next)
            @php($next = $summary->next)
            <div class="flex flex-col gap-1" data-next-appointment="{{ $next->ulid }}">
                <p class="font-semibold text-ink">
                    <time datetime="{{ $next->starts_at->toIso8601String() }}">
                        {{ __('shop.dashboard.next.at', ['date' => \App\Support\DateFormat::weekdayDayMonth($next->starts_at, $timezone), 'time' => \App\Support\DateFormat::time($next->starts_at, $timezone)]) }}
                    </time>
                </p>
                <p class="text-ink">
                    @if ($url = $customerUrl($next))
                        <a href="{{ $url }}" class="hover:underline">{{ $customerLabel($next) }}</a>
                    @else
                        {{ $customerLabel($next) }}
                    @endif
                </p>
                <p class="text-sm text-stone-600">
                    {{ $next->service_name }}
                    @if ($next->member)
                        · {{ __('shop.dashboard.today.with', ['name' => $next->member->display_name]) }}
                    @endif
                </p>
                <div class="mt-2"><x-ui.badge :status="$next->status->value">{{ $next->status->label() }}</x-ui.badge></div>
            </div>
        @else
            <x-ui.empty-state icon="clock" :title="__('shop.dashboard.next.empty')" compact>
                {{ __('shop.dashboard.next.empty_hint') }}
            </x-ui.empty-state>
        @endif
    </x-ui.card>
</div>
