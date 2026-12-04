{{-- Online requests waiting for confirmation (App\Livewire\Shop\Calendar\PendingRequestsList). Empty when there are none. --}}
<div wire:poll.60s.visible>
    @if ($count > 0)
        @php($collapsible = $count > \App\Livewire\Shop\Calendar\PendingRequestsList::SHOWN)
        {{-- Collapsible only with many requests; the choice is remembered per shop in localStorage. The key changes
             with $collapsible so Alpine starts afresh when the count crosses the threshold. --}}
        <section aria-labelledby="pending-requests-title" data-test="pending-requests"
                 wire:key="pending-requests-{{ $collapsible ? 'long' : 'short' }}"
                 x-data="{
                     key: @js('avanti:pending-requests-collapsed:'.$shop->id),
                     collapsible: @js($collapsible),
                     collapsed: false,
                     init() { this.collapsed = this.collapsible && localStorage.getItem(this.key) === '1' },
                     toggle() { this.collapsed = ! this.collapsed; localStorage.setItem(this.key, this.collapsed ? '1' : '0') },
                 }"
                 class="rounded-2xl border border-amber-300 bg-amber-50 p-4 sm:p-5">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-amber-200 text-amber-900" aria-hidden="true">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 8v4l2.5 2.5M12 21a9 9 0 100-18 9 9 0 000 18z" />
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                        <div class="min-w-0">
                            <h2 id="pending-requests-title" class="font-semibold text-ink">{{ trans_choice('calendar.pending.title', $count, ['count' => $count]) }}</h2>
                            <p class="mt-0.5 text-sm text-stone-700" x-show="! collapsed">{{ __('calendar.pending.intro') }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if (Route::has('shop.requests.index'))
                                <x-ui.button size="sm" variant="secondary" :href="route('shop.requests.index', ['shop' => $shop])" data-test="pending-requests-all">
                                    {{ __('calendar.pending.see_all', ['count' => $count]) }}
                                </x-ui.button>
                            @endif
                            @if ($collapsible)
                                <x-ui.button size="sm" variant="ghost" x-on:click="toggle()" aria-controls="pending-requests-rows"
                                             x-bind:aria-expanded="collapsed ? 'false' : 'true'" data-test="pending-requests-toggle">
                                    <span x-show="! collapsed">{{ __('calendar.pending.collapse') }}</span>
                                    <span x-show="collapsed" x-cloak>{{ __('calendar.pending.expand') }}</span>
                                </x-ui.button>
                            @endif
                        </div>
                    </div>

                    <div id="pending-requests-rows" x-show="! collapsed">
                        <ul class="mt-3 divide-y divide-amber-200 overflow-hidden rounded-xl bg-white ring-1 ring-amber-200">
                            @foreach ($requests as $request)
                                @php($when = \App\Support\DateFormat::weekdayDayMonth($request->starts_at, $shop->timezone).' '.\App\Support\DateFormat::time($request->starts_at, $shop->timezone))
                                @php($customer = $request->customer?->full_name ?? '')
                                <li wire:key="pending-{{ $request->ulid }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2.5 sm:flex-nowrap">
                                    <span class="w-full shrink-0 text-sm font-semibold text-ink capitalize tabular-nums sm:w-36">{{ $when }}</span>
                                    <span class="min-w-0 flex-1 text-sm">
                                        <span class="block truncate font-medium text-ink">{{ $customer }}</span>
                                        <span class="block truncate text-stone-600">{{ collect([$request->service_name, $request->member?->display_name])->filter()->implode(' · ') }}</span>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-2">
                                        @if ($answerable[$request->ulid] ?? false)
                                            <x-ui.button size="sm" wire:click="confirm('{{ $request->ulid }}')" data-test="pending-confirm"
                                                         aria-label="{{ __('calendar.pending.confirm_label', ['customer' => $customer, 'when' => $when]) }}">
                                                {{ __('calendar.pending.confirm') }}
                                            </x-ui.button>
                                        @endif
                                        @if ($inCalendar)
                                            <x-ui.button size="sm" variant="secondary"
                                                         x-on:click="Livewire.dispatch('open-appointment', { ulid: '{{ $request->ulid }}' })"
                                                         aria-label="{{ __('calendar.pending.open_label', ['customer' => $customer, 'when' => $when]) }}">
                                                {{ __('calendar.pending.open') }}
                                            </x-ui.button>
                                        @else
                                            <x-ui.button size="sm" variant="secondary"
                                                         :href="route('shop.calendar.index', ['shop' => $shop, 'data' => $request->starts_at->setTimezone($shop->timezone)->format('Y-m-d'), 'appuntamento' => $request->ulid])"
                                                         aria-label="{{ __('calendar.pending.open_label', ['customer' => $customer, 'when' => $when]) }}">
                                                {{ __('calendar.pending.open') }}
                                            </x-ui.button>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>

                        @if ($count > $requests->count())
                            <p class="mt-2 text-sm text-stone-700">{{ trans_choice('calendar.pending.more', $count - $requests->count(), ['count' => $count - $requests->count()]) }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    @endif
</div>
