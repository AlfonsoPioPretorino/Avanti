<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('appointments.index.title') }}</h1>
        <p class="text-stone-600">{{ __('appointments.index.intro') }}</p>
    </div>

    @include('account.partials.nav')

    <section aria-labelledby="upcoming-title" class="flex flex-col gap-3">
        <h2 id="upcoming-title" class="text-lg font-semibold">{{ __('appointments.index.upcoming') }}</h2>
        @if ($upcoming->isEmpty())
            <x-ui.card>
                <x-ui.empty-state icon="calendar" :title="__('appointments.index.no_upcoming')" compact>
                    {{ __('appointments.index.no_upcoming_hint') }}
                    @if (Route::has('search'))
                        <x-slot:action>
                            <x-ui.button :href="route('search')">{{ __('appointments.index.no_upcoming_action') }}</x-ui.button>
                        </x-slot:action>
                    @endif
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <ul class="flex flex-col gap-2" role="list">
                @foreach ($upcoming as $appointment)
                    @include('livewire.account.appointments.partials.row', ['appointment' => $appointment])
                @endforeach
            </ul>
        @endif
    </section>

    <section aria-labelledby="history-title" class="flex flex-col gap-3">
        <h2 id="history-title" class="text-lg font-semibold">{{ __('appointments.index.history') }}</h2>
        @if ($history->isEmpty())
            <x-ui.card>
                <x-ui.empty-state icon="clock" :title="__('appointments.index.no_history')" compact>
                    {{ __('appointments.index.no_history_hint') }}
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <ul class="flex flex-col gap-2" role="list">
                @foreach ($history as $appointment)
                    @include('livewire.account.appointments.partials.row', ['appointment' => $appointment])
                @endforeach
            </ul>
            {{ $history->links() }}
        @endif
    </section>
</div>
