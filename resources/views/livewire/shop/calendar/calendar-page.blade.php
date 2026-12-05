<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-ink">{{ __('calendar.title') }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ __('calendar.intro') }}</p>
        </div>
        <x-ui.button x-on:click="Livewire.dispatch('open-manual-booking', { memberId: $wire.member || null })" data-test="new-appointment">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <path d="M12 5v14M5 12h14" />
            </svg>
            {{ __('calendar.new') }}
        </x-ui.button>
    </div>

    <livewire:shop.calendar.pending-requests-list :shop="$shop" :in-calendar="true" />

    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
        @if ($canViewAll)
            {{-- The team view shows every member side by side: no member filter there. --}}
            <div class="w-full sm:w-64" x-data="{ team: false }" x-on:calendar-mode.window="team = $event.detail.team" x-show="! team">
                <x-ui.select wire:model.live="member" :label="__('calendar.filters.member')">
                    <option value="">{{ __('calendar.filters.all') }}</option>
                    @foreach ($members as $option)
                        <option value="{{ $option->id }}" wire:key="member-option-{{ $option->id }}">{{ $option->display_name }}</option>
                    @endforeach
                </x-ui.select>
            </div>
        @endif

        <label class="inline-flex items-center gap-2 py-2.5 text-sm font-medium text-ink">
            <input type="checkbox" wire:model.live="showCancelled"
                   class="size-4 rounded border-stone-500 text-brand-700 focus:ring-brand-700/30">
            {{ __('calendar.filters.show_cancelled') }}
        </label>

        <div class="flex flex-wrap items-center gap-2 py-2.5" role="group" aria-label="{{ __('calendar.filters.legend') }}">
            @foreach ($statuses as $status)
                <x-ui.badge :status="\App\Domain\Calendar\CalendarFeed::statusClass($status)" />
            @endforeach
        </div>
    </div>

    {{-- FullCalendar is loaded on demand (resources/js/calendar.js); Livewire never re-renders this block. --}}
    {{-- Full view (toolbar button "Schermo intero"): fixed over the page, below modals (z-40) and toasts. --}}
    <div wire:ignore
         x-data="shopCalendar(@js($config))"
         x-on:calendar-refresh.window="refreshed()"
         x-on:calendar-hours.window="setHours($event.detail)"
         x-on:keydown.escape.window="if (full && ! pending && ! document.querySelector('[data-modal-open]')) setFull(false)"
         x-bind:class="full ? 'fixed inset-0 z-[35] overflow-y-auto rounded-none p-2 sm:p-4' : 'min-h-[60vh] rounded-2xl p-2 shadow-sm ring-1 ring-stone-200 sm:p-4'"
         x-bind:role="full ? 'region' : null"
         x-bind:aria-label="full ? @js(__('calendar.views.full_view_region')) : null"
         class="min-h-[60vh] rounded-2xl bg-white p-2 shadow-sm ring-1 ring-stone-200 sm:p-4">
        <p x-show="! ready" class="p-6 text-sm text-stone-600" role="status">{{ __('calendar.loading') }}</p>
        <div x-ref="calendar" class="avanti-calendar" x-bind:class="full && 'avanti-calendar--full'"></div>

        {{-- Drag & drop / resize hit an availability rule: confirm explicitly, otherwise the event goes back. --}}
        <div x-show="pending" x-cloak x-on:keydown.escape.window="if (pending) cancelMove()"
             class="fixed inset-0 z-40 flex items-end justify-center sm:items-center sm:p-4">
            <div class="fixed inset-0 bg-ink/50" x-on:click="cancelMove()" aria-hidden="true"></div>
            <div x-trap.inert.noscroll="pending" role="alertdialog" aria-modal="true" aria-labelledby="calendar-conflicts-title"
                 class="relative w-full rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-md sm:rounded-2xl sm:p-6">
                <h2 id="calendar-conflicts-title" class="text-lg font-semibold text-ink">{{ __('calendar.conflicts.title') }}</h2>
                <p class="mt-3 text-stone-700">{{ __('calendar.conflicts.intro') }}</p>
                <ul class="mt-2 list-disc pl-5 text-sm text-stone-700">
                    <template x-for="label in (pending?.result.conflicts ?? [])" :key="label">
                        <li x-text="label"></li>
                    </template>
                </ul>
                <p x-show="! pending?.result.overridable" class="mt-3 text-sm font-medium text-red-700">
                    {{ __('calendar.conflicts.not_overridable') }}
                </p>
                <p x-show="pending?.result.overridable && pending?.result.overlap && ! pending?.result.canDoubleBook" class="mt-3 text-sm font-medium text-red-700">
                    {{ __('calendar.conflicts.overlap_forbidden') }}
                </p>
                <label x-show="pending?.result.overridable && pending?.result.overlap && pending?.result.canDoubleBook" class="mt-3 flex items-start gap-2 text-sm font-medium text-ink">
                    <input type="checkbox" x-model="doubleBook" class="mt-0.5 size-4 rounded border-stone-500 text-brand-700">
                    <span>{{ __('calendar.conflicts.double_book') }}</span>
                </label>
                <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-ui.button variant="secondary" x-on:click="cancelMove()">{{ __('calendar.conflicts.cancel') }}</x-ui.button>
                    <x-ui.button x-show="pending?.result.overridable && (! pending?.result.overlap || pending?.result.canDoubleBook)"
                                 x-bind:disabled="pending?.result.overlap && ! doubleBook"
                                 x-on:click="confirmMove()">
                        {{ __('calendar.conflicts.confirm') }}
                    </x-ui.button>
                </div>
            </div>
        </div>
    </div>

    <livewire:shop.calendar.appointment-panel :shop="$shop" />
    <livewire:shop.calendar.manual-booking :shop="$shop" />
</div>
