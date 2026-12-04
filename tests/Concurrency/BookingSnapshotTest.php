<?php

declare(strict_types=1);

use App\Actions\Booking\CreateAppointment;
use App\Domain\Calendar\ShopBooking;
use App\Enums\AppointmentSource;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\BookingWorld as W;

/*
 * InnoDB (REPEATABLE READ) fixes a transaction's snapshot at its first plain read. If a booking ran
 * inside an outer transaction that had already read something, the overlap re-check under the member
 * lock would read that old snapshot and miss an appointment committed meanwhile → double booking.
 *
 * Here request B (connection "second", manual booking from the calendar) reads the database while
 * resolving its customer — as creating a guest does — and request A books the same slot on "mysql"
 * and commits right then, before B takes the member lock. B must see A's appointment and stop.
 */

beforeEach(function () {
    config(['database.connections.second' => config('database.connections.mysql')]);
    DB::purge('second');
    DB::connection('second')->statement('SET SESSION innodb_lock_wait_timeout = 1');

    $this->w = W::create();
    $this->otherCustomer = Customer::factory()->for($this->w->shop)->forUser()->create();
    $this->actor = User::factory()->create();
});

afterEach(function () {
    DB::setDefaultConnection('mysql');
    DB::disconnect('second');
    CarbonImmutable::setTestNow();
    $this->truncateTablesForAllConnections();
});

it('a manual booking re-checks against appointments committed while it was resolving the customer', function () {
    $w = $this->w;

    $resolveCustomer = function () use ($w): Customer {
        DB::table('customers')->where('shop_id', $w->shop->id)->count(); // e.g. guest duplicate checks

        DB::setDefaultConnection('mysql');
        try {
            app(CreateAppointment::class)->handle($w->service, $w->customer, W::at('10:00'), $w->anna, AppointmentSource::Manual, null);
        } finally {
            DB::setDefaultConnection('second');
        }

        return $this->otherCustomer;
    };

    DB::setDefaultConnection('second');
    try {
        $outcome = app(ShopBooking::class)->create($w->service, $w->anna, W::at('10:00'), $resolveCustomer, $this->actor, null, null, false, false);
    } finally {
        DB::setDefaultConnection('mysql');
    }

    expect($outcome->isOk())->toBeFalse()
        ->and(Appointment::query()->withoutGlobalScopes()->where('shop_member_id', $w->anna->id)->count())->toBe(1);
});

it('deletes a guest created for a manual booking that then loses the race', function () {
    $w = $this->w;
    $guests = Customer::query()->withoutGlobalScopes()->withTrashed()->count();

    $outcome = app(ShopBooking::class)->create($w->service, $w->anna, W::at('10:00'), function () use ($w): Customer {
        $guest = Customer::factory()->for($w->shop)->create(['first_name' => 'Ospite']);
        app(CreateAppointment::class)->handle($w->service, $w->customer, W::at('10:00'), $w->anna, AppointmentSource::Manual, null);

        return $guest;
    }, $this->actor, null, null, false, false);

    expect($outcome->isOk())->toBeFalse()
        ->and(Customer::query()->withoutGlobalScopes()->withTrashed()->count())->toBe($guests);
});
