<?php

declare(strict_types=1);

use App\Domain\Shop\BookingSettings;
use App\Models\Shop;

it('has the documented defaults', function () {
    expect(BookingSettings::defaults()->toArray())->toBe([
        'auto_confirm' => true,
        'cancellation_notice_hours' => 24,
        'booking_horizon_days' => 60,
        'min_lead_time_minutes' => 60,
        'slot_interval_minutes' => 15,
        'max_future_bookings_per_customer' => 3,
        'auto_complete_after_hours' => 12,
    ]);
});

it('fills missing keys with defaults and ignores unknown keys', function () {
    $settings = BookingSettings::fromArray(['slot_interval_minutes' => '30', 'foo' => 'bar']);

    expect($settings->slotIntervalMinutes)->toBe(30)
        ->and($settings->bookingHorizonDays)->toBe(60)
        ->and($settings->toArray())->not->toHaveKey('foo');
});

it('allows turning auto complete off with null', function () {
    expect(BookingSettings::fromArray(['auto_complete_after_hours' => null])->autoCompleteAfterHours)->toBeNull();
});

it('derives a changed immutable copy', function () {
    $original = BookingSettings::defaults();
    $changed = $original->with(['auto_confirm' => false]);

    expect($changed->autoConfirm)->toBeFalse()
        ->and($original->autoConfirm)->toBeTrue();
});

it('rejects non numeric values', function () {
    BookingSettings::fromArray(['booking_horizon_days' => 'tanti']);
})->throws(InvalidArgumentException::class);

it('casts the model attribute from partial json', function () {
    $shop = (new Shop)->setRawAttributes(['booking_settings' => '{"min_lead_time_minutes":120}']);

    expect($shop->booking_settings)->toBeInstanceOf(BookingSettings::class)
        ->and($shop->booking_settings->minLeadTimeMinutes)->toBe(120)
        ->and($shop->booking_settings->cancellationNoticeHours)->toBe(24);
});

it('casts null or invalid json to defaults', function (?string $raw) {
    $shop = (new Shop)->setRawAttributes(['booking_settings' => $raw]);

    expect($shop->booking_settings)->toEqual(BookingSettings::defaults());
})->with([null, '', 'not-json', '[]']);

it('stores arrays and DTOs as full json', function () {
    $shop = new Shop;
    $shop->booking_settings = ['auto_confirm' => false];

    expect(json_decode($shop->getAttributes()['booking_settings'], true))
        ->toBe(BookingSettings::defaults()->with(['auto_confirm' => false])->toArray());

    $shop->booking_settings = BookingSettings::defaults();

    expect($shop->booking_settings->autoConfirm)->toBeTrue();
});
