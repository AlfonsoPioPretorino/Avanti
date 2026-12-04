<?php

declare(strict_types=1);

use App\Actions\Booking\CreateAppointment;
use App\Domain\CustomerBooking\CustomerBookingFlow;
use App\Domain\CustomerBooking\CustomerSlots;
use App\Enums\AppointmentSource;
use App\Models\Customer;
use Carbon\CarbonImmutable;
use Tests\Support\BookingWorld as W;

/*
 * A moved appointment keeps the duration and buffers it was booked with (RescheduleAppointment), so the
 * customer's reschedule picker must size its slots the same way, even after the shop changed the service.
 */

afterEach(fn () => CarbonImmutable::setTestNow());

it('offers only slots that fit the appointment\'s own timing, and every offered slot can be taken', function () {
    $w = W::create();
    $w->service->forceFill(['duration_minutes' => 60, 'buffer_after_minutes' => 10])->save();

    $mine = app(CreateAppointment::class)->handle($w->service, $w->customer, W::at('15:00'), $w->anna, AppointmentSource::Online, $w->user);
    $other = Customer::factory()->for($w->shop)->create();
    app(CreateAppointment::class)->handle($w->service, $other, W::at('10:00'), $w->anna, AppointmentSource::Manual, null); // blocks 10:00–11:10

    $w->service->forceFill(['duration_minutes' => 30, 'buffer_after_minutes' => 0])->save();

    $slots = app(CustomerSlots::class)->slots($w->shop, $w->service, $w->anna, W::DAY, ignoreAppointmentId: $mine->id);
    $starts = array_map(fn ($slot): string => $slot->startsAt->setTimezone('Europe/Rome')->format('H:i'), $slots);

    // 70 minutes are needed: 09:00 would run into the 10:00 booking, 09:30 too (a 30-minute picker offered it).
    expect($starts)->not->toContain('09:00')
        ->not->toContain('09:30')
        ->toContain('11:15');

    $option = collect($slots)->first(fn ($slot): bool => $slot->startsAt->equalTo(W::at('11:15')));
    $result = app(CustomerBookingFlow::class)->reschedule($mine->fresh(), $w->anna, $option, $w->user);

    expect($result->isOk())->toBeTrue()
        ->and($result->appointment->duration_minutes)->toBe(60);
});
