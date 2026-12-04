<div class="flex flex-col gap-6">
    <header class="flex flex-col gap-1">
        @if ($fixedCategory !== null && $category !== null)
            <p class="text-sm font-semibold text-brand-700">
                <a href="{{ route('search') }}" class="underline-offset-2 hover:underline">{{ __('search.title') }}</a>
                <span aria-hidden="true">/</span>
            </p>
            <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('search.category_page.heading', ['category' => $category->name]) }}</h1>
            <p class="text-stone-600">{{ __('search.category_page.intro', ['category' => mb_strtolower($category->name)]) }}</p>
        @else
            <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('search.heading') }}</h1>
            <p class="text-stone-600">{{ __('search.intro') }}</p>
        @endif
    </header>

    <form role="search" wire:submit="$refresh" class="grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 sm:grid-cols-[2fr_1.4fr_1.4fr_auto] sm:items-end sm:p-5"
          aria-label="{{ __('search.form_label') }}">
        <x-ui.input wire:model.live.debounce.400ms="q" name="q" type="search" :label="__('search.fields.q')" :placeholder="__('search.fields.q_placeholder')" maxlength="100" autocomplete="off" />
        <x-ui.input wire:model.live.debounce.400ms="citta" name="citta" type="search" :label="__('search.fields.city')" :placeholder="__('search.fields.city_placeholder')" maxlength="100" autocomplete="address-level2" />
        @if ($fixedCategory === null)
            <x-ui.select wire:model.live="categoria" name="categoria" :label="__('search.fields.category')"
                         :options="$categories->pluck('name', 'slug')->all()" :placeholder="__('search.fields.category_any')" :selected="$categoria" />
        @endif
        <x-ui.button type="submit" class="sm:mb-px">{{ __('search.submit') }}</x-ui.button>
    </form>

    {{-- "Near" search (App\Domain\Discovery\SearchArea): visitor position (opt-in) or around the typed city --}}
    <div class="flex flex-col gap-2" data-near-search
         x-data="nearMe(@js(['denied' => __('maps.search.denied'), 'unavailable' => __('maps.search.unavailable'), 'unsupported' => __('maps.search.unsupported')]))">
        <div class="flex flex-wrap items-center gap-3">
            @if ($area?->isAroundPosition())
                <span class="inline-flex min-h-11 items-center gap-2 rounded-full bg-brand-50 px-4 text-sm font-semibold text-brand-700 sm:min-h-9" data-near-active>
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3" /><path d="M12 2v3M12 19v3M2 12h3M19 12h3" stroke-linecap="round" /><circle cx="12" cy="12" r="7" /></svg>
                    {{ __('maps.search.near_you') }}
                </span>
                <x-ui.button variant="ghost" size="sm" wire:click="forgetPosition">{{ __('maps.search.stop') }}</x-ui.button>
            @else
                <x-ui.button variant="secondary" size="sm" x-on:click="locate()" x-bind:disabled="busy" data-near-me>
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3" /><path d="M12 2v3M12 19v3M2 12h3M19 12h3" stroke-linecap="round" /><circle cx="12" cy="12" r="7" /></svg>
                    <span x-show="! busy">{{ __('maps.search.near_me') }}</span>
                    <span x-show="busy" x-cloak>{{ __('maps.search.locating') }}</span>
                </x-ui.button>
            @endif

            @if ($area !== null || filled(trim($citta)))
                <div class="flex items-center gap-2">
                    <label for="field-raggio" class="text-sm font-medium text-ink">{{ __('maps.search.radius') }}</label>
                    <select id="field-raggio" wire:model.live="raggio"
                            class="min-h-11 rounded-xl border border-stone-500 bg-white px-3 py-1.5 text-sm text-ink focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:min-h-9">
                        @unless ($area?->isAroundPosition())
                            <option value="0">{{ __('maps.search.radius_city_only') }}</option>
                        @endunless
                        @foreach ($radiusOptions as $km)
                            <option value="{{ $km }}" @selected($area?->radiusKm === $km)>{{ __('maps.search.radius_option', ['km' => $km]) }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        @unless ($area?->isAroundPosition())
            <p class="text-sm text-stone-600">{{ __('maps.search.near_me_hint') }}</p>
        @endunless
        <p x-show="error" x-cloak x-text="error" class="text-sm font-medium text-red-700" role="alert"></p>
        @if ($cityNotFound)
            <p class="text-sm text-amber-800" role="status" data-city-not-found>{{ __('maps.search.city_not_found', ['city' => trim($citta)]) }}</p>
        @endif
    </div>

    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            {{-- Only the count is live: announcing the whole result list on every keystroke would be noise. --}}
            <p class="text-sm text-stone-600" role="status" aria-live="polite" data-results-count>
                {{ trans_choice('search.results_count', $shops->total(), ['count' => $shops->total()]) }}
            </p>
            @if ($hasFilters)
                <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">{{ __('search.clear') }}</x-ui.button>
            @endif
        </div>

        @if ($shops->isEmpty())
            <x-ui.card>
                <x-ui.empty-state icon="search" :title="__('search.empty.title')" compact class="py-4">
                    {{ $area !== null ? __('maps.search.empty_near', ['km' => $area->radiusKm]) : __('search.empty.text') }}
                    @if ($hasFilters)
                        <x-slot:action>
                            <x-ui.button variant="secondary" wire:click="clearFilters">{{ __('search.empty.clear') }}</x-ui.button>
                        </x-slot:action>
                    @endif
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" wire:loading.class="opacity-60">
                @foreach ($shops as $shop)
                    @php($logo = app(\App\Domain\Media\ImageProcessor::class)->url($shop->logo_path))
                    @php($slot = $nextSlots[$shop->id] ?? null)
                    <li wire:key="shop-{{ $shop->id }}">
                        <article class="relative flex h-full flex-col gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 transition focus-within:ring-2 focus-within:ring-brand-700 hover:shadow-md sm:p-5">
                            <div class="flex items-start gap-3">
                                @if ($logo)
                                    <img src="{{ $logo }}" alt="" width="56" height="56" loading="lazy" class="size-14 shrink-0 rounded-xl object-cover ring-1 ring-stone-200">
                                @else
                                    <span class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-xl font-semibold text-brand-700" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop->name, 0, 1)) }}</span>
                                @endif
                                <div class="min-w-0">
                                    <h2 class="text-base font-semibold leading-snug">
                                        <a href="{{ route('shops.show', $shop) }}" class="after:absolute after:inset-0 after:rounded-2xl focus:outline-none">{{ $shop->name }}</a>
                                    </h2>
                                    <p class="text-sm text-stone-600">
                                        {{ $shop->category?->name }}@if ($shop->city) · {{ $shop->city }}@endif
                                    </p>
                                    @if ($area !== null && $shop->getAttribute('distance_km') !== null)
                                        <p class="text-sm font-semibold text-ink" data-distance>{{ \App\Domain\Geo\Distance::label((float) $shop->getAttribute('distance_km')) }}</p>
                                    @endif
                                </div>
                            </div>

                            @if (filled($shop->description))
                                <p class="text-sm text-stone-700">{{ \Illuminate\Support\Str::limit((string) $shop->description, 140) }}</p>
                            @endif

                            <p class="mt-auto flex items-center gap-1.5 text-sm" data-next-slot>
                                <svg class="size-4 shrink-0 {{ $slot ? 'text-emerald-700' : 'text-stone-500' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" stroke-linecap="round" /></svg>
                                @if ($slot)
                                    <span><span class="text-stone-600">{{ __('search.next_slot.label') }}</span> <span class="font-semibold text-ink">{{ \App\Domain\Discovery\NextFreeSlot::label($slot, $shop->timezone) }}</span></span>
                                @else
                                    <span class="text-stone-600">{{ __('search.next_slot.none') }}</span>
                                @endif
                            </p>
                        </article>
                    </li>
                @endforeach
            </ul>

            @if ($shops->hasPages())
                <nav class="flex items-center justify-center gap-3 text-sm" aria-label="{{ __('search.pagination.label') }}">
                    <x-ui.button variant="secondary" size="sm" wire:click="previousPage('pagina')" :disabled="$shops->onFirstPage()">{!! __('pagination.previous') !!}</x-ui.button>
                    <span>{{ __('search.pagination.page', ['current' => $shops->currentPage(), 'last' => $shops->lastPage()]) }}</span>
                    <x-ui.button variant="secondary" size="sm" wire:click="nextPage('pagina')" :disabled="! $shops->hasMorePages()">{!! __('pagination.next') !!}</x-ui.button>
                </nav>
            @endif
        @endif
    </div>
</div>
