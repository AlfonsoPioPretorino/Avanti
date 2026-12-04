{{-- "Richieste da confermare" (App\Livewire\Shop\Requests\RequestIndex). --}}
@php
    $timezone = $shop->timezone;
    $pageAnswerable = collect($answerable)->filter()->keys()->values()->all();
@endphp

<div class="mx-auto flex max-w-5xl flex-col gap-6">
    <div>
        <h1 class="text-2xl font-bold text-ink">{{ __('requests.title') }}</h1>
        <p class="mt-1 text-sm text-stone-600">{{ __('requests.intro') }}</p>
    </div>

    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
        @if ($canViewAll)
            <div class="w-full sm:w-64">
                <x-ui.select wire:model.live="member" :label="__('requests.filters.member')">
                    <option value="">{{ __('requests.filters.all_members') }}</option>
                    @foreach ($members as $option)
                        <option value="{{ $option->id }}" wire:key="member-option-{{ $option->id }}">{{ $option->display_name }}</option>
                    @endforeach
                </x-ui.select>
            </div>
        @endif
        <div class="w-full sm:w-64">
            <x-ui.select wire:model.live="period" :label="__('requests.filters.period')" :options="$periods" />
        </div>
    </div>

    <x-ui.card :padding="false">
        @if ($requests->isEmpty())
            <x-ui.empty-state icon="calendar" :title="__('requests.empty')">
                {{ $member !== '' || $period !== '' ? __('requests.empty_filtered_hint') : __('requests.empty_hint') }}
            </x-ui.empty-state>
        @else
            @if ($pageAnswerable !== [])
                <x-slot:header class="flex flex-wrap items-center justify-between gap-3">
                    <label class="inline-flex items-center gap-2 text-sm font-medium text-ink">
                        <input type="checkbox" data-test="select-all"
                               x-bind:checked="$wire.selected.length > 0 && $wire.selected.length === {{ count($pageAnswerable) }}"
                               x-on:change="$wire.selected = $event.target.checked ? @js($pageAnswerable) : []"
                               class="size-4 rounded border-stone-500 text-brand-700 focus:ring-brand-700/30">
                        {{ __('requests.bulk.select_page') }}
                    </label>
                    <span class="flex flex-wrap items-center gap-2">
                        <x-ui.button size="sm" variant="secondary" wire:click="askRejectSelected" x-bind:disabled="$wire.selected.length === 0" data-test="reject-selected">
                            {{ __('requests.bulk.reject') }}
                            <span x-show="$wire.selected.length > 0" x-text="'(' + $wire.selected.length + ')'" class="tabular-nums"></span>
                        </x-ui.button>
                        <x-ui.button size="sm" wire:click="confirmSelected" x-bind:disabled="$wire.selected.length === 0" data-test="confirm-selected">
                            {{ __('requests.bulk.confirm') }}
                            <span x-show="$wire.selected.length > 0" x-text="'(' + $wire.selected.length + ')'" class="tabular-nums"></span>
                        </x-ui.button>
                    </span>
                </x-slot:header>
            @endif

            <ul class="divide-y divide-stone-200">
                @foreach ($requests as $request)
                    @php($when = \App\Support\DateFormat::weekdayDayMonth($request->starts_at, $timezone).' '.\App\Support\DateFormat::time($request->starts_at, $timezone))
                    @php($customer = $request->customer?->full_name ?? __('shop.dashboard.deleted_customer'))
                    @php($canAnswer = $answerable[$request->ulid] ?? false)
                    <li wire:key="request-{{ $request->ulid }}" data-request="{{ $request->ulid }}"
                        class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3 sm:flex-nowrap sm:px-6">
                        <span class="flex w-6 shrink-0 justify-center">
                            @if ($canAnswer)
                                <input type="checkbox" wire:model="selected" value="{{ $request->ulid }}"
                                       aria-label="{{ __('requests.bulk.select_label', ['customer' => $customer, 'when' => $when]) }}"
                                       class="size-4 rounded border-stone-500 text-brand-700 focus:ring-brand-700/30">
                            @endif
                        </span>
                        <a href="{{ route('shop.calendar.index', ['shop' => $shop, 'data' => $request->starts_at->setTimezone($timezone)->format('Y-m-d'), 'appuntamento' => $request->ulid]) }}"
                           class="group min-w-0 flex-1 rounded-lg"
                           aria-label="{{ __('calendar.pending.open_label', ['customer' => $customer, 'when' => $when]) }}">
                            <span class="block text-sm font-semibold text-ink capitalize tabular-nums">
                                <time datetime="{{ $request->starts_at->toIso8601String() }}">{{ $when }}</time>
                            </span>
                            <span class="block truncate font-medium text-ink group-hover:underline">{{ $customer }}</span>
                            <span class="flex items-center gap-2 truncate text-sm text-stone-600">
                                @if ($request->member)
                                    <span class="inline-block size-2.5 shrink-0 rounded-full" style="background-color: {{ $request->member->calendar_color }}" aria-hidden="true"></span>
                                @endif
                                {{ collect([$request->service_name, $request->member?->display_name])->filter()->implode(' · ') }}
                            </span>
                        </a>
                        @if ($canAnswer)
                            <span class="flex w-full shrink-0 items-center justify-end gap-2 sm:w-auto">
                                <x-ui.button size="sm" variant="secondary" wire:click="askReject('{{ $request->ulid }}')" data-test="request-reject"
                                             aria-label="{{ __('requests.reject.label', ['customer' => $customer, 'when' => $when]) }}">
                                    {{ __('requests.reject.action') }}
                                </x-ui.button>
                                <x-ui.button size="sm" wire:click="confirm('{{ $request->ulid }}')" data-test="request-confirm"
                                             aria-label="{{ __('calendar.pending.confirm_label', ['customer' => $customer, 'when' => $when]) }}">
                                    {{ __('calendar.pending.confirm') }}
                                </x-ui.button>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($requests->total() > 0)
            <x-slot:footer class="flex flex-wrap items-center justify-between gap-3 text-sm text-stone-600">
                <span>{{ trans_choice('calendar.pending.title', $requests->total(), ['count' => $requests->total()]) }}</span>
                @if ($requests->hasPages())
                    <nav class="flex items-center gap-3" aria-label="{{ __('requests.page', ['current' => $requests->currentPage(), 'last' => $requests->lastPage()]) }}">
                        <x-ui.button variant="secondary" size="sm" wire:click="previousPage('pagina')" :disabled="$requests->onFirstPage()">{!! __('pagination.previous') !!}</x-ui.button>
                        <span>{{ __('requests.page', ['current' => $requests->currentPage(), 'last' => $requests->lastPage()]) }}</span>
                        <x-ui.button variant="secondary" size="sm" wire:click="nextPage('pagina')" :disabled="! $requests->hasMorePages()">{!! __('pagination.next') !!}</x-ui.button>
                    </nav>
                @endif
            </x-slot:footer>
        @endif
    </x-ui.card>

    <x-ui.modal name="reject-request" :title="__('requests.reject.title')">
        <form wire:submit="reject" class="flex flex-col gap-4">
            <p class="text-sm text-stone-600">{{ __('requests.reject.intro') }}</p>
            <x-ui.input wire:model="rejectReason" maxlength="255" :label="__('requests.reject.reason')" :hint="__('requests.reject.reason_hint')" />
            <div class="flex justify-end gap-3">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'reject-request')">{{ __('requests.reject.keep') }}</x-ui.button>
                <x-ui.button type="submit" variant="danger" data-test="reject-submit">{{ __('requests.reject.submit') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal name="reject-selected" :title="__('requests.bulk.reject_title')">
        <form wire:submit="rejectSelected" class="flex flex-col gap-4">
            <p class="text-sm text-stone-600">
                <span x-text="@js(__('requests.bulk.reject_count_prefix')) + ' ' + $wire.selected.length" class="font-semibold text-ink tabular-nums"></span>.
                {{ __('requests.bulk.reject_intro') }}
            </p>
            <x-ui.input wire:model="rejectReason" maxlength="255" :label="__('requests.reject.reason')" :hint="__('requests.bulk.reject_reason_hint')" />
            <div class="flex justify-end gap-3">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'reject-selected')">{{ __('requests.reject.keep') }}</x-ui.button>
                <x-ui.button type="submit" variant="danger" data-test="reject-selected-submit">{{ __('requests.bulk.reject_submit') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
