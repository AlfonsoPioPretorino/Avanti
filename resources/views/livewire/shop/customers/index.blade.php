@php
    $customers = $this->customers;
    $timezone = $shop->timezone;
@endphp

<div class="mx-auto flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-ink">{{ __('customers.index.title') }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ __('customers.index.intro') }}</p>
        </div>
        @can('create', [\App\Models\Customer::class, $shop])
            <x-ui.button x-on:click="$dispatch('open-modal', 'new-customer')">{{ __('customers.index.add') }}</x-ui.button>
        @endcan
    </div>

    <div class="max-w-md">
        <x-ui.input type="search" wire:model.live.debounce.300ms="search" id="customer-search"
                    :label="__('customers.index.search')" :placeholder="__('customers.index.search_placeholder')"
                    autocomplete="off" maxlength="100" />
    </div>

    <x-ui.card :padding="false">
        @if ($customers->isEmpty())
            @if (trim($search) === '')
                <x-ui.empty-state icon="users" :title="__('customers.index.empty')">
                    {{ __('customers.index.empty_hint') }}
                    @can('create', [\App\Models\Customer::class, $shop])
                        <x-slot:action>
                            <x-ui.button variant="secondary" x-on:click="$dispatch('open-modal', 'new-customer')">{{ __('customers.index.add') }}</x-ui.button>
                        </x-slot:action>
                    @endcan
                </x-ui.empty-state>
            @else
                <x-ui.empty-state icon="search" :title="__('customers.index.no_results')">
                    {{ __('customers.index.no_results_hint') }}
                    <x-slot:action>
                        <x-ui.button variant="secondary" wire:click="$set('search', '')">{{ __('customers.index.clear_search') }}</x-ui.button>
                    </x-slot:action>
                </x-ui.empty-state>
            @endif
        @else
            {{-- Scrolls sideways on phones; focusable so keyboard users can scroll it too. --}}
            <div class="overflow-x-auto" role="region" tabindex="0" aria-label="{{ __('ui.scrollable_table', ['label' => __('customers.index.caption')]) }}">
                <table class="min-w-full divide-y divide-stone-200 text-sm">
                    <caption class="sr-only">{{ __('customers.index.caption') }}</caption>
                    <thead class="bg-stone-50 text-left text-xs font-semibold tracking-wide text-stone-600 uppercase">
                        <tr>
                            <th scope="col" class="px-5 py-3 sm:px-6">{{ __('customers.index.columns.name') }}</th>
                            <th scope="col" class="px-3 py-3">{{ __('customers.index.columns.contact') }}</th>
                            <th scope="col" class="px-3 py-3">{{ __('customers.index.columns.last_visit') }}</th>
                            <th scope="col" class="px-3 py-3 text-right">{{ __('customers.index.columns.visits') }}</th>
                            <th scope="col" class="px-5 py-3 text-right sm:px-6">{{ __('customers.index.columns.no_shows') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-200">
                        @foreach ($customers as $customer)
                            <tr wire:key="customer-{{ $customer->ulid }}" class="hover:bg-stone-50">
                                <td class="px-5 py-3 sm:px-6">
                                    <a href="{{ route('shop.customers.show', ['shop' => $shop, 'customer' => $customer]) }}"
                                       class="font-medium text-brand-700 hover:underline">{{ $customer->full_name }}</a>
                                    @if (! $customer->isGuest())
                                        <span class="sr-only">({{ __('customers.show.registered') }})</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-stone-700">
                                    @if ($customer->phone)
                                        <span class="block whitespace-nowrap">{{ \App\Support\Phone::formatInternational($customer->phone) ?? $customer->phone }}</span>
                                    @endif
                                    @if ($customer->email)
                                        <span class="block break-all text-stone-600">{{ $customer->email }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap text-stone-700">
                                    {{ $customer->last_visit_at
                                        ? \App\Support\DateFormat::date(\Carbon\CarbonImmutable::parse($customer->last_visit_at, 'UTC'), $timezone)
                                        : __('customers.index.never') }}
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ $customer->visits_count }}</td>
                                <td class="px-5 py-3 text-right tabular-nums sm:px-6">
                                    @if ($customer->no_show_count > 0)
                                        <x-ui.badge variant="danger">{{ $customer->no_show_count }}</x-ui.badge>
                                    @else
                                        0
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($customers->total() > 0)
            <x-slot:footer class="flex flex-wrap items-center justify-between gap-3 text-sm text-stone-600">
                <span>{{ trans_choice('customers.index.count', $customers->total(), ['count' => $customers->total()]) }}</span>
                @if ($customers->hasPages())
                    <nav class="flex items-center gap-3" aria-label="{{ __('customers.index.page', ['current' => $customers->currentPage(), 'last' => $customers->lastPage()]) }}">
                        <x-ui.button variant="secondary" size="sm" wire:click="previousPage" :disabled="$customers->onFirstPage()">{!! __('pagination.previous') !!}</x-ui.button>
                        <span>{{ __('customers.index.page', ['current' => $customers->currentPage(), 'last' => $customers->lastPage()]) }}</span>
                        <x-ui.button variant="secondary" size="sm" wire:click="nextPage" :disabled="! $customers->hasMorePages()">{!! __('pagination.next') !!}</x-ui.button>
                    </nav>
                @endif
            </x-slot:footer>
        @endif
    </x-ui.card>

    @can('create', [\App\Models\Customer::class, $shop])
        <x-ui.modal name="new-customer" :title="__('customers.create.title')" :show="$errors->any()">
            <form wire:submit="create" class="flex flex-col gap-4" novalidate>
                <p class="text-sm text-stone-600">{{ __('customers.create.intro') }}</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input wire:model="first_name" :label="__('customers.labels.first_name')" maxlength="80" autocomplete="off" required />
                    <x-ui.input wire:model="last_name" :label="__('customers.labels.last_name')" maxlength="80" autocomplete="off" />
                </div>
                <x-ui.input wire:model="phone" type="tel" :label="__('customers.labels.phone')" :hint="__('customers.create.contact_hint')" maxlength="30" autocomplete="off" />
                <x-ui.input wire:model="email" type="email" :label="__('customers.labels.email')" maxlength="255" autocomplete="off" />
                <div class="flex justify-end gap-3">
                    <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'new-customer')">{{ __('customers.create.cancel') }}</x-ui.button>
                    <x-ui.button type="submit">{{ __('customers.create.submit') }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</div>
