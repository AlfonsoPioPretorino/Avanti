<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('account.favourites.title') }}</h1>
        <p class="text-stone-600">{{ __('account.favourites.intro') }}</p>
    </div>

    @include('account.partials.nav')

    @if ($available->isEmpty() && $unavailable->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="heart" :title="__('account.favourites.empty')" compact>
                {{ __('account.favourites.empty_hint') }}
                @if (Route::has('search'))
                    <x-slot:action>
                        <x-ui.button :href="route('search')">{{ __('account.favourites.search') }}</x-ui.button>
                    </x-slot:action>
                @endif
            </x-ui.empty-state>
        </x-ui.card>
    @endif

    @if ($available->isNotEmpty())
        <ul class="grid gap-4 sm:grid-cols-2" role="list">
            @foreach ($available as $shop)
                <li wire:key="fav-{{ $shop->ulid }}">
                    <x-ui.card class="h-full">
                        <div class="flex items-start gap-4">
                            <div class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-cream ring-1 ring-stone-200">
                                @if ($logos[$shop->id] ?? null)
                                    <img src="{{ $logos[$shop->id] }}" alt="{{ __('account.favourites.logo_alt', ['name' => $shop->name]) }}" class="size-full object-contain">
                                @else
                                    <span class="text-xl font-semibold text-brand-700" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop->name, 0, 1)) }}</span>
                                @endif
                            </div>
                            <div class="flex min-w-0 flex-1 flex-col gap-1">
                                <h2 class="truncate font-semibold">
                                    @if (Route::has('shops.show'))
                                        <a href="{{ route('shops.show', $shop) }}" class="hover:underline">{{ $shop->name }}</a>
                                    @else
                                        {{ $shop->name }}
                                    @endif
                                </h2>
                                <p class="text-sm text-stone-600">{{ collect([$shop->category?->name, $shop->city])->filter()->implode(' · ') }}</p>
                            </div>
                        </div>
                        <x-slot:footer class="flex flex-wrap justify-end gap-2">
                            <x-ui.button size="sm" variant="ghost" wire:click="remove('{{ $shop->ulid }}')"
                                         aria-label="{{ __('account.favourites.remove_label', ['name' => $shop->name]) }}">{{ __('account.favourites.remove') }}</x-ui.button>
                            @if (Route::has('shops.show'))
                                <x-ui.button size="sm" variant="secondary" :href="route('shops.show', $shop)">{{ __('account.favourites.open') }}</x-ui.button>
                            @endif
                        </x-slot:footer>
                    </x-ui.card>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($unavailable->isNotEmpty())
        <section aria-labelledby="favourites-unavailable" class="flex flex-col gap-3">
            <div class="flex flex-col gap-1">
                <h2 id="favourites-unavailable" class="text-lg font-semibold">{{ __('account.favourites.unavailable_title') }}</h2>
                <p class="text-sm text-stone-600">{{ __('account.favourites.unavailable_hint') }}</p>
            </div>
            <x-ui.card :padding="false">
                <ul class="divide-y divide-stone-200" role="list">
                    @foreach ($unavailable as $shop)
                        <li wire:key="fav-off-{{ $shop->ulid }}" class="flex items-center justify-between gap-3 px-5 py-3 sm:px-6">
                            <div class="flex min-w-0 flex-col">
                                <span class="truncate font-medium">{{ $shop->name }}</span>
                                <span class="text-sm text-stone-600">{{ __('account.favourites.unavailable') }}</span>
                            </div>
                            <x-ui.button size="sm" variant="ghost" wire:click="remove('{{ $shop->ulid }}')"
                                         aria-label="{{ __('account.favourites.remove_label', ['name' => $shop->name]) }}">{{ __('account.favourites.remove') }}</x-ui.button>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        </section>
    @endif
</div>
