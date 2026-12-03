<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Settings;

use App\Actions\Shop\UpdateBookingSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;

final class Booking extends SettingsPage
{
    public bool $auto_confirm = true;

    public int|string|null $cancellation_notice_hours = null;

    public int|string|null $booking_horizon_days = null;

    public int|string|null $min_lead_time_minutes = null;

    public int|string|null $slot_interval_minutes = null;

    public int|string|null $max_future_bookings_per_customer = null;

    public int|string|null $auto_complete_after_hours = null;

    protected function fillForm(): void
    {
        foreach ($this->shop->booking_settings->toArray() as $key => $value) {
            $this->{$key} = $value;
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'auto_confirm' => ['boolean'],
            'cancellation_notice_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'booking_horizon_days' => ['required', 'integer', 'min:1', 'max:365'],
            'min_lead_time_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'slot_interval_minutes' => ['required', 'integer', Rule::in(UpdateBookingSettings::SLOT_INTERVALS)],
            'max_future_bookings_per_customer' => ['required', 'integer', 'min:1', 'max:20'],
            'auto_complete_after_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
        ];
    }

    public function save(): void
    {
        $this->authorizeAction();

        $data = $this->validate();
        $data['auto_complete_after_hours'] = $data['auto_complete_after_hours'] === null || $data['auto_complete_after_hours'] === ''
            ? null
            : (int) $data['auto_complete_after_hours'];

        app(UpdateBookingSettings::class)->handle($this->shop, $data);

        $this->fillForm();
        $this->saved();
    }

    public function render(): View
    {
        return $this->page('livewire.shop.settings.booking', __('settings.tabs.booking'), [
            'slotIntervals' => UpdateBookingSettings::SLOT_INTERVALS,
        ]);
    }
}
