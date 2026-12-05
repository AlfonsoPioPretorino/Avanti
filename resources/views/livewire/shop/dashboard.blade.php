<div class="mx-auto flex max-w-5xl flex-col gap-6">
    <div>
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-bold text-ink">{{ $shop->name }}</h1>
            @if ($published)
                <x-ui.badge variant="success">{{ __('onboarding.dashboard.published') }}</x-ui.badge>
            @else
                <x-ui.badge variant="warning">{{ __('onboarding.dashboard.draft') }}</x-ui.badge>
            @endif
            @if (Route::has('shop.calendar.index'))
                <x-ui.button class="ml-auto" :href="route('shop.calendar.index', ['shop' => $shop, 'nuovo' => 1])">{{ __('shop.dashboard.new_appointment') }}</x-ui.button>
            @endif
        </div>
        <p class="mt-2 text-stone-600">
            {{ __('shop.dashboard.welcome', ['name' => auth()->user()?->first_name]) }}
        </p>
        @if ($published)
            <p class="mt-1 text-sm text-stone-600">
                {{ __('onboarding.dashboard.public_page') }}:
                <a href="{{ $publicUrl }}" class="font-medium break-all text-brand-700 hover:underline">{{ $publicUrl }}</a>
            </p>
        @endif
    </div>

    <livewire:shop.calendar.pending-requests-list :shop="$shop" />

    @include('livewire.shop.partials.dashboard-agenda', ['summary' => $summary, 'shop' => $shop])

    {{-- Statistics are owner-only and not in the phone bottom bar: reachable from here on every screen. --}}
    @if ($isOwner && Route::has('shop.analytics.index'))
        <div>
            <a href="{{ route('shop.analytics.index', ['shop' => $shop]) }}" data-test="analytics-link"
               class="text-sm font-medium text-brand-700 hover:underline">{{ __('analytics.dashboard_link') }}</a>
        </div>
    @endif
    @if ($isOwner && Route::has('shop.ratings.index'))
        <div>
            <a href="{{ route('shop.ratings.index', ['shop' => $shop]) }}" data-test="ratings-link"
               class="text-sm font-medium text-brand-700 hover:underline">{{ __('ratings.owner.dashboard_link') }}</a>
        </div>
    @endif
    @include('livewire.shop.inventory.partials.low-stock-alert', ['lowStock' => $lowStock, 'shop' => $shop, 'linkProducts' => $linkProducts])

    @if ($checklist)
        <x-ui.card>
            <x-slot:header class="flex items-center justify-between gap-3">
                <span>{{ __('onboarding.checklist.title') }}</span>
                <x-ui.badge>{{ __('onboarding.checklist.progress', ['done' => $checklist->completedCount(), 'total' => $checklist->totalCount()]) }}</x-ui.badge>
            </x-slot:header>

            <p class="mb-4 text-sm text-stone-600">
                {{ $shop->is_published ? __('onboarding.dashboard.not_visible') : __('onboarding.checklist.intro') }}
            </p>

            @include('livewire.shop.onboarding.partials.checklist', ['checklist' => $checklist, 'linkSteps' => false])

            <x-slot:footer class="flex justify-end">
                @if ($checklist->canPublish())
                    <x-ui.button :href="route('shop.onboarding', ['shop' => $shop, 'passo' => count(\App\Livewire\Shop\Onboarding\Wizard::STEPS)])">
                        {{ __('onboarding.dashboard.publish_cta') }}
                    </x-ui.button>
                @else
                    <x-ui.button :href="route('shop.onboarding', ['shop' => $shop])">{{ __('onboarding.checklist.continue') }}</x-ui.button>
                @endif
            </x-slot:footer>
        </x-ui.card>
    @elseif ($published && $isOwner)
        <div>
            <a href="{{ route('shop.onboarding', ['shop' => $shop, 'passo' => count(\App\Livewire\Shop\Onboarding\Wizard::STEPS)]) }}"
               class="text-sm font-medium text-brand-700 hover:underline">{{ __('onboarding.dashboard.manage') }}</a>
        </div>
    @endif
</div>
