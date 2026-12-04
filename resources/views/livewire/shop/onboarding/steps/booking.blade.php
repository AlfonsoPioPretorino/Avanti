<div class="grid gap-6">
    <p class="text-sm text-stone-600">{{ __('onboarding.booking.intro') }}</p>

    <fieldset class="flex flex-col gap-3">
        <legend class="mb-1 text-sm font-medium text-ink">{{ __('onboarding.booking.confirm_label') }}</legend>
        <label class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-stone-200">
            <input type="radio" name="auto_confirm" value="1" @checked($auto_confirm) x-on:change="$wire.auto_confirm = true"
                   class="mt-0.5 size-4 border-stone-500 text-accent focus:ring-brand-700/30">
            <span><span class="block text-sm font-medium text-ink">{{ __('onboarding.booking.auto') }}</span>
                <span class="block text-sm text-stone-600">{{ __('onboarding.booking.auto_hint') }}</span></span>
        </label>
        <label class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-stone-200">
            <input type="radio" name="auto_confirm" value="0" @checked(! $auto_confirm) x-on:change="$wire.auto_confirm = false"
                   class="mt-0.5 size-4 border-stone-500 text-accent focus:ring-brand-700/30">
            <span><span class="block text-sm font-medium text-ink">{{ __('onboarding.booking.manual') }}</span>
                <span class="block text-sm text-stone-600">{{ __('onboarding.booking.manual_hint') }}</span></span>
        </label>
    </fieldset>

    <div class="grid gap-5 sm:grid-cols-2">
        <x-ui.input wire:model="cancellation_notice_hours" type="number" min="0" max="168" inputmode="numeric"
                    :label="__('settings.booking.cancellation_notice_hours')" :hint="__('settings.booking.cancellation_notice_hours_hint')" required />
        <x-ui.input wire:model="min_lead_time_minutes" type="number" min="0" max="10080" step="5" inputmode="numeric"
                    :label="__('settings.booking.min_lead_time_minutes')" :hint="__('settings.booking.min_lead_time_minutes_hint')" required />
        <x-ui.select wire:model="slot_interval_minutes" :label="__('settings.booking.slot_interval_minutes')" :selected="$slot_interval_minutes" required
                     :options="collect($slotIntervals)->mapWithKeys(fn ($m) => [$m => __('settings.booking.slot_interval_option', ['minutes' => $m])])->all()" />
        <x-ui.input wire:model="booking_horizon_days" type="number" min="1" max="365" inputmode="numeric"
                    :label="__('settings.booking.booking_horizon_days')" required />
    </div>
    <p class="text-sm text-stone-600">{{ __('onboarding.booking.more_hint') }}</p>
</div>
