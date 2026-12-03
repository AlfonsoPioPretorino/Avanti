<div class="mx-auto max-w-3xl">
    @include('livewire.shop.settings.partials.tabs', ['current' => 'shop.settings.booking'])

    <form wire:submit="save" novalidate>
        <x-ui.card>
            <x-slot:header>{{ __('settings.booking.title') }}</x-slot:header>

            <p class="mb-5 text-sm text-stone-600">{{ __('settings.booking.intro') }}</p>

            <div class="grid gap-6">
                <label class="flex items-start gap-3">
                    <input type="checkbox" wire:model="auto_confirm" aria-describedby="auto-confirm-hint"
                           class="mt-0.5 size-5 shrink-0 rounded border-stone-300 text-accent focus:ring-2 focus:ring-brand-700/30">
                    <span>
                        <span class="block text-sm font-medium text-ink">{{ __('settings.booking.auto_confirm') }}</span>
                        <span id="auto-confirm-hint" class="block text-sm text-stone-600">{{ __('settings.booking.auto_confirm_hint') }}</span>
                    </span>
                </label>

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input wire:model="cancellation_notice_hours" type="number" min="0" max="168" inputmode="numeric"
                                :label="__('settings.booking.cancellation_notice_hours')"
                                :hint="__('settings.booking.cancellation_notice_hours_hint')" required />
                    <x-ui.input wire:model="booking_horizon_days" type="number" min="1" max="365" inputmode="numeric"
                                :label="__('settings.booking.booking_horizon_days')" required />
                    <x-ui.input wire:model="min_lead_time_minutes" type="number" min="0" max="10080" step="5" inputmode="numeric"
                                :label="__('settings.booking.min_lead_time_minutes')"
                                :hint="__('settings.booking.min_lead_time_minutes_hint')" required />
                    <x-ui.select wire:model="slot_interval_minutes" :label="__('settings.booking.slot_interval_minutes')"
                                 :selected="$slot_interval_minutes" required
                                 :options="collect($slotIntervals)->mapWithKeys(fn ($m) => [$m => __('settings.booking.slot_interval_option', ['minutes' => $m])])->all()" />
                    <x-ui.input wire:model="max_future_bookings_per_customer" type="number" min="1" max="20" inputmode="numeric"
                                :label="__('settings.booking.max_future_bookings_per_customer')" required />
                    <x-ui.input wire:model="auto_complete_after_hours" type="number" min="1" max="168" inputmode="numeric"
                                :label="__('settings.booking.auto_complete_after_hours')"
                                :hint="__('settings.booking.auto_complete_after_hours_hint')" />
                </div>
            </div>

            <x-slot:footer class="flex justify-end">
                <x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.card>
    </form>
</div>
