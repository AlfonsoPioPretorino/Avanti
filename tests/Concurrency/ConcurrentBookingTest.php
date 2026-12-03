<?php

declare(strict_types=1);

use App\Actions\Booking\CreateAppointment;
use App\Domain\Booking\AvailabilityConflict;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Enums\AppointmentSource;
use App\Events\AppointmentBooked;
use App\Models\Appointment;
use App\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\BookingWorld as W;

/*
 * Two real MySQL connections ("mysql" = request 1, "second" = request 2) on committed data.
 * Request 2 is started while request 1 holds the staff-member lock: it must WAIT on that lock
 * (here it gives up after innodb_lock_wait_timeout = 1 s) and, once request 1 has committed,
 * it must get SlotNoLongerAvailable. Exactly one appointment exists at the end.
 */

beforeEach(function () {
    config(['database.connections.second' => config('database.connections.mysql')]);
    DB::purge('second');
    DB::connection('second')->statement('SET SESSION innodb_lock_wait_timeout = 1');

    $this->w = W::create();
    $this->otherCustomer = Customer::factory()->for($this->w->shop)->forUser()->create();
});

afterEach(function () {
    DB::setDefaultConnection('mysql');
    DB::disconnect('second');
    CarbonImmutable::setTestNow();
    // Leave an empty database for the RefreshDatabase suites that may run after this one.
    $this->truncateTablesForAllConnections();
});

/** Runs $callback with "second" as the default connection (models, DB::transaction, DB::table). */
function onSecondConnection(callable $callback): mixed
{
    DB::setDefaultConnection('second');

    try {
        return $callback();
    } finally {
        DB::setDefaultConnection('mysql');
    }
}

it('serialises two bookings of the same slot: the second waits for the lock, then fails', function () {
    $w = $this->w;
    $book = fn (Customer $customer) => app(CreateAppointment::class)->handle(
        $w->service, $customer, W::at('10:00'), $w->anna, AppointmentSource::Online, null,
    );

    $secondRequest = null;

    DB::listen(function (QueryExecuted $query) use ($book, &$secondRequest) {
        // Request 1 has just locked the member row (inside its transaction, nothing inserted yet).
        if ($secondRequest !== null || $query->connectionName !== 'mysql'
            || ! str_contains($query->sql, '`shop_members`') || ! str_contains($query->sql, 'for update')) {
            return;
        }

        $started = microtime(true);

        try {
            onSecondConnection(fn () => $book($this->otherCustomer));
            $secondRequest = ['outcome' => 'booked', 'waited' => microtime(true) - $started];
        } catch (QueryException $e) {
            $secondRequest = ['outcome' => (string) ($e->errorInfo[1] ?? $e->getCode()), 'waited' => microtime(true) - $started];
        }
    });

    $first = $book($w->customer);

    // Request 2 blocked on the member lock until the lock wait timeout (MySQL error 1205).
    expect($secondRequest['outcome'])->toBe('1205')
        ->and($secondRequest['waited'])->toBeGreaterThan(0.9);

    // Retried after request 1 committed: the slot is gone.
    try {
        onSecondConnection(fn () => $book($this->otherCustomer));
        $this->fail('The second booking should have failed.');
    } catch (SlotNoLongerAvailable $e) {
        expect($e->conflicts)->toBe([AvailabilityConflict::Overlap]);
    }

    expect(Appointment::query()->count())->toBe(1)
        ->and(Appointment::query()->first()->id)->toBe($first->id)
        ->and(DB::connection('second')->table('appointments')->count())->toBe(1);
});

it('lets the second request through on a different member, without waiting', function () {
    $w = $this->w;

    DB::connection('second')->beginTransaction();
    DB::connection('second')->table('shop_members')->where('id', $w->anna->id)->lockForUpdate()->first();

    try {
        $started = microtime(true);
        $appointment = app(CreateAppointment::class)->handle($w->service, $w->customer, W::at('10:00'), $w->bruno, AppointmentSource::Online, null);

        expect($appointment->shop_member_id)->toBe($w->bruno->id)
            ->and(microtime(true) - $started)->toBeLessThan(0.9);
    } finally {
        DB::connection('second')->rollBack();
    }
});

it('moves "anyone" to the next member when the first one was just taken', function () {
    $w = $this->w;
    app(CreateAppointment::class)->handle($w->service, $w->customer, W::at('10:00'), $w->anna, AppointmentSource::Online, null);

    $appointment = onSecondConnection(fn () => app(CreateAppointment::class)->handle($w->service, $this->otherCustomer, W::at('10:00'), null, AppointmentSource::Online, null));

    expect($appointment->shop_member_id)->toBe($w->bruno->id)
        ->and(Appointment::query()->count())->toBe(2);
});

it('dispatches AppointmentBooked only after the commit', function () {
    $w = $this->w;
    $seenCommitted = null;

    Event::listen(AppointmentBooked::class, function (AppointmentBooked $event) use (&$seenCommitted) {
        // Visible from another connection = committed.
        $seenCommitted = DB::connection('second')->table('appointments')->where('id', $event->appointment->id)->exists();
    });

    app(CreateAppointment::class)->handle($w->service, $w->customer, W::at('10:00'), $w->anna, AppointmentSource::Online, null);

    expect($seenCommitted)->toBeTrue();
});
