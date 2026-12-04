<?php

declare(strict_types=1);

use App\Actions\Booking\ChangeAppointmentStatus;
use App\Actions\Booking\CreateAppointment;
use App\Actions\Booking\RescheduleAppointment;
use App\Actions\Scheduler\AutoCompleteAppointments;
use App\Actions\Scheduler\SendAppointmentReminders;
use App\Actions\Scheduler\SendHolidayReminders;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Notifications\Appointments\AppointmentReminder;
use App\Notifications\HolidayClosuresReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BookingWorld as W;

/*
 * Scheduled jobs (docs/02-ARCHITECTURE.md §6): 24 h reminders, auto-complete, yearly holiday reminders.
 * BookingWorld: booked on Monday 2027-01-04 09:00 Rome for Monday 2027-01-11 10:00 Rome (09:00 UTC).
 */

afterEach(fn () => CarbonImmutable::setTestNow());

function schedBook(W $w, string $time = '10:00'): Appointment
{
    $appointment = app(CreateAppointment::class)->handle($w->service, $w->customer, W::at($time), $w->anna, AppointmentSource::Online, $w->user);
    Notification::fake();

    return $appointment;
}

function runAutoComplete(string $utc): int
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC'));

    return app(AutoCompleteAppointments::class)->handle();
}

function runReminders(string $utc): int
{
    return app(SendAppointmentReminders::class)->handle(CarbonImmutable::parse($utc, 'UTC'));
}

describe('24 h reminders', function () {
    beforeEach(function () {
        $this->w = W::create();
        Notification::fake();
    });

    it('sends one reminder when the appointment enters the 24 h window, never twice', function () {
        $appointment = schedBook($this->w);

        expect(runReminders('2027-01-10 08:59'))->toBe(0);
        Notification::assertNothingSent();

        expect(runReminders('2027-01-10 09:00'))->toBe(1)
            ->and(runReminders('2027-01-10 09:15'))->toBe(0);

        Notification::assertSentToTimes($this->w->user, AppointmentReminder::class, 1);
        expect($appointment->fresh()->reminder_sent_at)->not->toBeNull();
    });

    it('skips bookings made less than 24 h before the start', function () {
        CarbonImmutable::setTestNow('2027-01-10 20:00:00');
        schedBook($this->w);

        expect(runReminders('2027-01-10 20:15'))->toBe(0);
        Notification::assertNothingSent();
    });

    it('respects the customer opt-out', function () {
        $this->w->user->forceFill(['notify_reminders' => false])->save();
        schedBook($this->w, '10:00');

        expect(runReminders('2027-01-10 09:30'))->toBe(0);
        Notification::assertNothingSent();
    });

    it('sends a fresh reminder after a move made before the 24 h window', function () {
        $appointment = schedBook($this->w, '10:00');

        CarbonImmutable::setTestNow('2027-01-08 09:00:00');
        app(RescheduleAppointment::class)->handle($appointment->fresh(), W::at('11:00'), null, null);
        Notification::fake();

        expect($appointment->fresh()->reminder_sent_at)->toBeNull()
            ->and(runReminders('2027-01-10 09:59'))->toBe(0)
            ->and(runReminders('2027-01-10 10:00'))->toBe(1);
    });

    it('sends no reminder after a move into the 24 h window', function () {
        $appointment = schedBook($this->w, '10:00');
        expect(runReminders('2027-01-10 09:00'))->toBe(1);

        CarbonImmutable::setTestNow('2027-01-10 09:05:00');
        app(RescheduleAppointment::class)->handle($appointment->fresh(), W::at('09:00'), null, null); // 22h55m ahead
        Notification::fake();

        expect($appointment->fresh()->reminder_sent_at)->not->toBeNull()
            ->and(runReminders('2027-01-10 09:15'))->toBe(0);
    });

    it('sends no reminder after a confirmation given inside the 24 h window, one after an earlier one', function () {
        $w = W::create(['auto_confirm' => false]);
        $late = schedBook($w, '10:00');
        $early = schedBook($w, '15:00');

        CarbonImmutable::setTestNow('2027-01-09 12:00:00');
        app(ChangeAppointmentStatus::class)->handle($early->fresh(), AppointmentStatus::Confirmed, null);
        CarbonImmutable::setTestNow('2027-01-10 18:00:00');
        app(ChangeAppointmentStatus::class)->handle($late->fresh(), AppointmentStatus::Confirmed, null);
        Notification::fake();

        expect(runReminders('2027-01-10 18:15'))->toBe(1); // the 15:00 one only
        Notification::assertSentToTimes($w->user, AppointmentReminder::class, 1);
        expect($early->fresh()->reminder_sent_at)->not->toBeNull()
            ->and(runReminders('2027-01-11 08:00'))->toBe(0);
    });

    it('runs through the artisan command', function () {
        schedBook($this->w);
        CarbonImmutable::setTestNow('2027-01-10 09:00:00');

        $this->artisan('avanti:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($this->w->user, AppointmentReminder::class, 1);
    });
});

describe('auto-complete', function () {
    it('completes confirmed appointments once ends_at + the shop setting has passed', function () {
        $w = W::create(['auto_complete_after_hours' => 12]);
        $appointment = schedBook($w); // ends 09:30 UTC

        expect(runAutoComplete('2027-01-11 21:29'))->toBe(0)
            ->and($appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed);

        expect(runAutoComplete('2027-01-11 21:30'))->toBe(1)
            ->and($appointment->fresh()->status)->toBe(AppointmentStatus::Completed)
            ->and(runAutoComplete('2027-01-12 09:00'))->toBe(0);
    });

    it('does nothing when the shop turned it off, and leaves pending requests alone', function () {
        $off = W::create(['auto_complete_after_hours' => null]);
        $confirmed = schedBook($off);

        $manual = W::create(['auto_confirm' => false]);
        $pending = schedBook($manual);

        expect(runAutoComplete('2027-02-01 00:00'))->toBe(0)
            ->and($confirmed->fresh()->status)->toBe(AppointmentStatus::Confirmed)
            ->and($pending->fresh()->status)->toBe(AppointmentStatus::Pending);
    });
});

describe('holiday reminders', function () {
    beforeEach(fn () => Notification::fake());

    it('e-mails active shop owners next year\'s holidays, not staff or suspended shops', function () {
        $shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
        $owner = ShopMember::factory()->for($shop)->owner()->create();
        $staff = ShopMember::factory()->for($shop)->staff()->create();

        $suspended = Shop::factory()->suspended()->create(['timezone' => 'Europe/Rome']);
        $suspendedOwner = ShopMember::factory()->for($suspended)->owner()->create();

        expect(app(SendHolidayReminders::class)->handle(CarbonImmutable::parse('2026-12-01 08:00', 'UTC')))->toBe(1);

        Notification::assertSentTo($owner->user, HolidayClosuresReminder::class);
        Notification::assertNotSentTo([$staff->user, $suspendedOwner->user], HolidayClosuresReminder::class);
    });

    it('skips shops without a reachable owner', function () {
        $shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
        ShopMember::factory()->for($shop)->staff()->create();

        expect(app(SendHolidayReminders::class)->handle(CarbonImmutable::parse('2026-12-01 08:00', 'UTC')))->toBe(0);
        Notification::assertNothingSent();
    });
});

it('lists both holidays when two fall on the same date', function () {
    $shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $owner = ShopMember::factory()->for($shop)->owner()->create();

    $mail = (new HolidayClosuresReminder($shop, 2038, [
        ['date' => CarbonImmutable::parse('2038-04-25'), 'key' => 'easter', 'name' => 'Pasqua'],
        ['date' => CarbonImmutable::parse('2038-04-25'), 'key' => 'liberation', 'name' => 'Festa della Liberazione'],
    ]))->toMail($owner->user);

    expect(array_values($mail->viewData['details']))->toBe(['Pasqua · Festa della Liberazione']);
});
