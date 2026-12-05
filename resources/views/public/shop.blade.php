{{-- Public shop page /s/{slug} (route shops.show). Data: App\Domain\Discovery\PublicShopProfile. --}}
@use('App\Support\Money')
@use('App\Support\Phone')
@php
    $address = $profile->address();
    $todayIso = now($shop->timezone)->isoWeekday();
    $phone = $shop->getAttribute('phone');
    $email = $shop->getAttribute('email');
    $description = trim((string) $shop->getAttribute('description'));
    $photoUrls = $profile->photos->values()->map(fn ($photo, $i) => [
        'src' => $profile->photoUrl($photo),
        'alt' => $photo->caption ?: __('public.shop.photo_alt', ['shop' => $shop->name, 'position' => $i + 1]),
    ]);
@endphp

<x-layouts.public
    :title="$shop->city ? __('public.shop.meta_title_city', ['shop' => $shop->name, 'city' => $shop->city]) : $shop->name"
    :description="$description !== '' ? $description : __('public.shop.meta_description', ['shop' => $shop->name, 'category' => mb_strtolower((string) $shop->category?->name)])"
    :canonical="$profile->url"
    :og-image="$profile->ogImage()"
    og-type="business.business">
    @push('head')
        <script type="application/ld+json">{!! $profile->structuredData() !!}</script>
    @endpush

    <div class="flex flex-col gap-6 sm:gap-8" style="--accent: {{ $profile->accent }}" data-accent="{{ $profile->accent }}">
        {{-- Hero: cover, logo, name, main actions --}}
        <section aria-labelledby="shop-name" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-stone-200">
            @if ($profile->coverUrl)
                <img src="{{ $profile->coverUrl }}" alt="" width="1600" height="600" class="aspect-[8/3] w-full object-cover" fetchpriority="high">
            @else
                <div class="bg-brand-gradient aspect-[8/2] w-full sm:aspect-[8/1.5]" aria-hidden="true"></div>
            @endif

            <div class="flex flex-col gap-4 px-5 pb-5 sm:flex-row sm:items-end sm:justify-between sm:px-6 sm:pb-6">
                <div class="flex items-end gap-4">
                    @if ($profile->logoUrl)
                        <img src="{{ $profile->logoUrl }}" alt="{{ __('public.shop.logo_alt', ['shop' => $shop->name]) }}" width="96" height="96"
                             class="-mt-10 size-20 shrink-0 rounded-2xl bg-white object-cover shadow-md ring-4 ring-white sm:-mt-12 sm:size-24">
                    @else
                        <span class="-mt-10 flex size-20 shrink-0 items-center justify-center rounded-2xl bg-brand-50 text-3xl font-semibold text-brand-700 shadow-md ring-4 ring-white sm:-mt-12 sm:size-24" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop->name, 0, 1)) }}</span>
                    @endif
                    <div class="min-w-0 pt-3">
                        <h1 id="shop-name" class="text-2xl font-semibold tracking-tight text-balance sm:text-3xl">{{ $shop->name }}</h1>
                        <p class="text-sm text-stone-600">
                            @if ($shop->category)
                                <a href="{{ route('categories.show', $shop->category->slug) }}" class="underline-offset-2 hover:underline">{{ $shop->category->name }}</a>
                            @endif
                            @if ($shop->city) · {{ $shop->city }}@endif
                        </p>
                        @include('public.partials.rating-summary', ['summary' => \App\Domain\Ratings\RatingSummary::for($shop), 'href' => '#valutazioni'])
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    @if ($canBook && $profile->hasServices())
                        <x-ui.button :href="route('booking.create', ['shop' => $shop])" size="lg" class="flex-1 sm:flex-none" data-book-main>
                            {{ __('public.shop.book') }}
                        </x-ui.button>
                    @endif
                    <livewire:public.favourite-button :shop="$shop" />
                </div>
            </div>
        </section>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
            <div class="flex flex-col gap-6">
                @if ($description !== '')
                    <x-ui.card>
                        <h2 class="mb-2 text-lg font-semibold text-accent">{{ __('public.shop.about') }}</h2>
                        <p class="whitespace-pre-line text-stone-700">{{ $description }}</p>
                    </x-ui.card>
                @endif

                {{-- Services grouped by service category --}}
                <section aria-labelledby="services-title">
                    <x-ui.card>
                        <h2 id="services-title" class="text-lg font-semibold text-accent">{{ __('public.shop.services') }}</h2>

                        @forelse ($profile->serviceGroups as $group)
                            <div class="mt-4" data-service-group>
                                @if ($group['name'] !== null)
                                    <h3 class="mb-1 text-sm font-semibold tracking-wide text-stone-600 uppercase">{{ $group['name'] }}</h3>
                                @endif
                                <ul class="divide-y divide-stone-200">
                                    @foreach ($group['services'] as $service)
                                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3" data-service="{{ $service->id }}">
                                            <div class="min-w-0 flex-1">
                                                <p class="font-medium text-ink">{{ $service->name }}</p>
                                                @if (filled($service->description))
                                                    <p class="text-sm text-stone-600">{{ \Illuminate\Support\Str::limit((string) $service->description, 160) }}</p>
                                                @endif
                                                <p class="text-sm text-stone-600">
                                                    {{ __('public.shop.duration', ['minutes' => $service->duration_minutes]) }}
                                                    ·
                                                    <span class="font-medium text-ink">{{ $service->price_cents === null ? __('public.shop.price_on_request') : Money::format($service->price_cents) }}</span>
                                                </p>
                                            </div>
                                            @if ($canBook)
                                                <x-ui.button :href="route('booking.create', ['shop' => $shop, 'servizio' => $service->id])" size="sm"
                                                             aria-label="{{ __('public.shop.book_service', ['service' => $service->name]) }}">
                                                    {{ __('public.shop.book') }}
                                                </x-ui.button>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @empty
                            <p class="mt-2 text-sm text-stone-600">{{ __('public.shop.no_services') }}</p>
                        @endforelse
                    </x-ui.card>
                </section>

                @if ($profile->staff->isNotEmpty())
                    <section aria-labelledby="staff-title">
                        <x-ui.card>
                            <h2 id="staff-title" class="text-lg font-semibold text-accent">{{ __('public.shop.staff') }}</h2>
                            <ul class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                                @foreach ($profile->staff as $member)
                                    <li class="flex flex-col items-center gap-2 text-center" data-staff="{{ $member->id }}">
                                        <x-ui.avatar :src="$profile->photoUrl($member)" :name="$member->display_name" size="lg" tone="soft" decorative />
                                        <span class="text-sm font-medium">{{ $member->display_name }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </x-ui.card>
                    </section>
                @endif

                @if ($photoUrls->isNotEmpty())
                    <section aria-labelledby="gallery-title"
                             x-data="{ open: false, index: 0, photos: @js($photoUrls->values()),
                                       show(i) { this.index = i; this.open = true },
                                       next() { this.index = (this.index + 1) % this.photos.length },
                                       prev() { this.index = (this.index - 1 + this.photos.length) % this.photos.length } }"
                             x-on:keydown.escape.window="open = false">
                        <x-ui.card>
                            <h2 id="gallery-title" class="text-lg font-semibold text-accent">{{ __('public.shop.gallery') }}</h2>
                            <ul class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                @foreach ($photoUrls as $i => $photo)
                                    <li>
                                        <button type="button" x-on:click="show({{ $i }})" class="block w-full overflow-hidden rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
                                                aria-label="{{ __('public.shop.open_photo', ['position' => $i + 1, 'total' => $photoUrls->count()]) }}">
                                            <img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" loading="lazy" class="aspect-[4/3] w-full object-cover transition hover:scale-105 motion-reduce:transition-none motion-reduce:hover:scale-100">
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </x-ui.card>

                        <div x-show="open" x-cloak x-trap.inert.noscroll="open" role="dialog" aria-modal="true" aria-label="{{ __('public.shop.gallery') }}"
                             x-on:keydown.arrow-right="next()" x-on:keydown.arrow-left="prev()"
                             class="fixed inset-0 z-50 flex items-center justify-center bg-ink/90 p-4">
                            <img :src="photos[index]?.src" :alt="photos[index]?.alt" class="max-h-[85dvh] max-w-full rounded-xl object-contain">
                            <p class="absolute bottom-[max(1rem,env(safe-area-inset-bottom))] left-1/2 -translate-x-1/2 rounded-full bg-white px-3 py-1 text-sm text-ink" aria-live="polite" x-text="(index + 1) + ' / ' + photos.length"></p>
                            <button type="button" x-on:click="open = false" class="absolute top-4 right-4 inline-flex size-11 items-center justify-center rounded-full bg-white text-ink" aria-label="{{ __('ui.close') }}">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke-linecap="round" /></svg>
                            </button>
                            <template x-if="photos.length > 1">
                                <div>
                                    <button type="button" x-on:click="prev()" class="absolute top-1/2 left-2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white text-ink sm:left-4" aria-label="{{ __('public.shop.previous_photo') }}">
                                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                    </button>
                                    <button type="button" x-on:click="next()" class="absolute top-1/2 right-2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white text-ink sm:right-4" aria-label="{{ __('public.shop.next_photo') }}">
                                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </section>
                @endif

                <livewire:public.shop-ratings :shop="$shop" />
            </div>

            <aside class="flex flex-col gap-6" aria-label="{{ __('public.shop.info') }}">
                {{-- Contacts --}}
                @if ($address || $phone || $email || $profile->website || $profile->socialLinks !== [])
                    <x-ui.card>
                        <h2 class="text-lg font-semibold text-accent">{{ __('public.shop.contacts') }}</h2>
                        <dl class="mt-3 flex flex-col gap-3 text-sm">
                            @if ($address)
                                <div>
                                    <dt class="font-medium text-stone-600">{{ __('public.shop.address') }}</dt>
                                    <dd><address class="not-italic">{{ $address }}</address></dd>
                                </div>
                            @endif
                            @if ($phone)
                                <div>
                                    <dt class="font-medium text-stone-600">{{ __('public.shop.phone') }}</dt>
                                    <dd><a href="tel:{{ Phone::toE164($phone) ?? $phone }}" class="font-medium text-accent underline-offset-2 hover:underline">{{ Phone::formatInternational($phone) ?? $phone }}</a></dd>
                                </div>
                            @endif
                            @if ($email)
                                <div>
                                    <dt class="font-medium text-stone-600">{{ __('public.shop.email') }}</dt>
                                    <dd><a href="mailto:{{ $email }}" class="font-medium break-all text-accent underline-offset-2 hover:underline">{{ $email }}</a></dd>
                                </div>
                            @endif
                            @if ($profile->website)
                                <div>
                                    <dt class="font-medium text-stone-600">{{ __('public.shop.website') }}</dt>
                                    <dd><a href="{{ $profile->website }}" target="_blank" rel="noopener noreferrer nofollow" class="font-medium break-all text-accent underline-offset-2 hover:underline">{{ preg_replace('#^https?://(www\.)?#i', '', rtrim($profile->website, '/')) }}<span class="sr-only"> {{ __('public.shop.new_tab') }}</span></a></dd>
                                </div>
                            @endif
                        </dl>

                        @if ($profile->socialLinks !== [])
                            <ul class="mt-4 flex flex-wrap gap-2" aria-label="{{ __('public.shop.social') }}">
                                @foreach ($profile->socialLinks as $network => $link)
                                    <li>
                                        <a href="{{ $link }}" target="_blank" rel="noopener noreferrer nofollow" data-social="{{ $network }}"
                                           title="{{ __('public.social.'.$network) }}"
                                           class="inline-flex size-11 items-center justify-center rounded-full text-accent ring-1 ring-stone-300 transition hover:bg-stone-50 hover:ring-current">
                                            <x-ui.social-icon :network="$network" />
                                            <span class="sr-only">{{ __('public.social.'.$network) }} {{ __('public.shop.new_tab') }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.card>
                @endif

                {{-- Map: Leaflet + OSM tiles, loaded only when scrolled into view --}}
                @if ($map = $profile->mapConfig())
                    <section aria-labelledby="map-title" data-shop-map>
                        <x-ui.card :padding="false">
                            <h2 id="map-title" class="px-5 pt-5 text-lg font-semibold text-accent sm:px-6">{{ __('maps.shop.title') }}</h2>
                            <div x-data="shopMap(@js($map))" x-intersect.once="show()" class="mt-3">
                                <div x-ref="map" class="relative z-0 h-60 w-full bg-stone-100" role="img" aria-label="{{ __('maps.shop.map_label', ['shop' => $shop->name]) }}">
                                    <p x-show="! map" class="flex h-full items-center justify-center text-sm text-stone-600">{{ __('maps.shop.loading') }}</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-x-4 gap-y-2 px-5 py-4 text-sm sm:px-6">
                                <a href="{{ $profile->directionsUrl() }}" target="_blank" rel="noopener noreferrer" class="font-medium text-accent underline-offset-2 hover:underline" data-directions>{{ __('maps.shop.directions') }}<span class="sr-only"> {{ __('public.shop.new_tab') }}</span></a>
                                <a href="{{ $profile->openStreetMapUrl() }}" target="_blank" rel="noopener noreferrer" class="font-medium text-accent underline-offset-2 hover:underline">{{ __('maps.shop.open_osm') }}<span class="sr-only"> {{ __('public.shop.new_tab') }}</span></a>
                            </div>
                        </x-ui.card>
                    </section>
                @endif

                {{-- Opening hours --}}
                <section aria-labelledby="hours-title">
                    <x-ui.card>
                        <h2 id="hours-title" class="text-lg font-semibold text-accent">{{ __('public.shop.hours') }}</h2>
                        <dl class="mt-3 flex flex-col gap-1.5 text-sm">
                            @foreach ($profile->hours as $isoDay => $ranges)
                                <div @class(['flex justify-between gap-4', 'font-semibold' => $isoDay === $todayIso]) data-day="{{ $isoDay }}">
                                    <dt>{{ __('hours.days.'.$isoDay) }}@if ($isoDay === $todayIso)<span class="sr-only"> ({{ __('public.shop.today') }})</span>@endif</dt>
                                    <dd class="text-right {{ $ranges === [] ? 'text-stone-600' : 'text-ink' }}">{{ $ranges === [] ? __('public.shop.closed') : implode(', ', $ranges) }}</dd>
                                </div>
                            @endforeach
                        </dl>

                        @if ($profile->closures->isNotEmpty())
                            <div class="mt-4 rounded-xl bg-amber-50 p-3 text-sm ring-1 ring-amber-200" data-closures>
                                <h3 class="font-semibold text-ink">{{ __('public.shop.upcoming_closures') }}</h3>
                                <ul class="mt-1 flex flex-col gap-1 text-stone-700">
                                    @foreach ($profile->closures as $closure)
                                        <li>
                                            @if ($closure->starts_on->equalTo($closure->ends_on))
                                                {{ __('public.shop.closure_day', ['date' => $closure->starts_on->format('d/m/Y')]) }}
                                            @else
                                                {{ __('public.shop.closure_range', ['from' => $closure->starts_on->format('d/m/Y'), 'to' => $closure->ends_on->format('d/m/Y')]) }}
                                            @endif
                                            @if ($closure->isPartial())
                                                · {{ __('public.shop.closure_hours', ['range' => $closure->timeLabel()]) }}
                                            @endif
                                            @if (filled($closure->reason))
                                                · {{ $closure->reason }}
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </x-ui.card>
                </section>
            </aside>
        </div>
    </div>
</x-layouts.public>
