{{-- Appointments during an absence or a closure (App\Livewire\Shop\UnavailableAppointmentsBanner). Empty when there are none. --}}
<div wire:poll.60s.visible>
    @if ($count > 0)
        <section aria-labelledby="unavailable-appointments-title" data-test="unavailable-appointments"
                 class="mx-4 mt-4 rounded-2xl border-2 border-red-600 bg-red-50 p-4 shadow-sm sm:mx-6 sm:p-5">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 inline-flex size-8 shrink-0 animate-pulse items-center justify-center rounded-full bg-red-600 text-white motion-reduce:animate-none" aria-hidden="true">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <h2 id="unavailable-appointments-title" class="font-semibold text-red-900">
                        {{ trans_choice('calendar.unavailable.title', $count, ['count' => $count]) }}
                    </h2>
                    <p class="mt-0.5 text-sm text-ink">{{ __('calendar.unavailable.intro') }}</p>

                    <ul class="mt-3 divide-y divide-red-200 overflow-hidden rounded-xl bg-white ring-1 ring-red-200">
                        @foreach ($appointments as $appointment)
                            @php($when = \App\Support\DateFormat::weekdayDayMonth($appointment->starts_at, $shop->timezone).' '.\App\Support\DateFormat::time($appointment->starts_at, $shop->timezone))
                            @php($customer = $appointment->customer?->full_name ?? __('shop.dashboard.deleted_customer'))
                            @php($member = $appointment->member?->display_name)
                            @php($reason = $appointment->time_off_conflict ? __('calendar.unavailable.reason_time_off', ['member' => $member]) : __('calendar.unavailable.reason_closure'))
                            <li wire:key="unavailable-{{ $appointment->ulid }}">
                                <a href="{{ route('shop.calendar.index', ['shop' => $shop, 'data' => $appointment->starts_at->setTimezone($shop->timezone)->format('Y-m-d'), 'appuntamento' => $appointment->ulid]) }}"
                                   class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2.5 hover:bg-red-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-red-700 sm:flex-nowrap"
                                   aria-label="{{ __('calendar.unavailable.open_label', ['customer' => $customer, 'when' => $when, 'reason' => $reason]) }}">
                                    <span class="w-full shrink-0 text-sm font-semibold text-ink capitalize tabular-nums sm:w-36">{{ $when }}</span>
                                    <span class="min-w-0 flex-1 text-sm">
                                        <span class="block truncate font-medium text-ink">{{ $customer }}</span>
                                        <span class="block truncate text-stone-600">{{ collect([$appointment->service_name, $member])->filter()->implode(' · ') }}</span>
                                    </span>
                                    <span class="shrink-0 rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">{{ $reason }}</span>
                                    <span class="shrink-0 text-sm font-semibold text-brand-700" aria-hidden="true">{{ __('calendar.unavailable.resolve') }} →</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($count > $appointments->count())
                        <p class="mt-2 text-sm text-stone-700">{{ trans_choice('calendar.unavailable.more', $count - $appointments->count(), ['count' => $count - $appointments->count()]) }}</p>
                    @endif
                </div>
            </div>
        </section>
    @endif
</div>
