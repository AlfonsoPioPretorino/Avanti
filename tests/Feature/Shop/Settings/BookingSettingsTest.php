<?php

declare(strict_types=1);

use App\Livewire\Shop\Settings\Booking;
use App\Models\Shop;
use App\Models\ShopMember;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

it('loads the current settings and saves changes', function () {
    Livewire::actingAs($this->owner)
        ->test(Booking::class, ['shop' => $this->shop])
        ->assertSet('auto_confirm', true)
        ->assertSet('slot_interval_minutes', 15)
        ->set('auto_confirm', false)
        ->set('cancellation_notice_hours', '48')
        ->set('booking_horizon_days', '90')
        ->set('min_lead_time_minutes', '30')
        ->set('slot_interval_minutes', '10')
        ->set('max_future_bookings_per_customer', '5')
        ->set('auto_complete_after_hours', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->shop->fresh()->booking_settings->toArray())->toBe([
        'auto_confirm' => false,
        'cancellation_notice_hours' => 48,
        'booking_horizon_days' => 90,
        'min_lead_time_minutes' => 30,
        'slot_interval_minutes' => 10,
        'max_future_bookings_per_customer' => 5,
        'auto_complete_after_hours' => null,
    ]);
});

it('validates booking settings', function (string $field, mixed $value) {
    Livewire::actingAs($this->owner)
        ->test(Booking::class, ['shop' => $this->shop])
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors($field);
})->with([
    'slot interval not allowed' => ['slot_interval_minutes', '20'],
    'negative notice' => ['cancellation_notice_hours', '-1'],
    'horizon zero' => ['booking_horizon_days', '0'],
    'horizon too long' => ['booking_horizon_days', '400'],
    'lead time not a number' => ['min_lead_time_minutes', 'abc'],
    'max bookings zero' => ['max_future_bookings_per_customer', '0'],
    'auto complete zero' => ['auto_complete_after_hours', '0'],
    'required' => ['booking_horizon_days', ''],
]);

it('re-authorises the save action', function () {
    $component = Livewire::actingAs($this->owner)->test(Booking::class, ['shop' => $this->shop]);

    $this->actingAs($this->staff);

    $component->set('auto_confirm', false)->call('save')->assertForbidden();

    expect($this->shop->fresh()->booking_settings->autoConfirm)->toBeTrue();
});
