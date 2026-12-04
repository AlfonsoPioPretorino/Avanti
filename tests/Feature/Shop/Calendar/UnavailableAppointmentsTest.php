<?php

declare(strict_types=1);

use App\Domain\Calendar\UnavailableAppointments;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentStatus;
use App\Livewire\Shop\Calendar\CalendarPage;
use App\Livewire\Shop\Hours\Closures;
use App\Livewire\Shop\Hours\StaffTimeOff;
use App\Livewire\Shop\UnavailableAppointmentsBanner;
use App\Models\Appointment;
use App\Models\Closure;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * Appointments during an absence of their collaborator or a shop closure added after they were booked
 * (UnavailableAppointments): warned right away, shown in a banner on every shop page and highlighted on
 * the calendar until they are moved or cancelled.
 */

beforeEach(function () {
    // Monday 04/01/2027 09:00 in Rome (CET = UTC+1).
    CarbonImmutable::setTestNow('2027-01-04 08:00:00');

    $this->shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare']);
    $this->owner = $this->ownerMember->user;
    $this->marco = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco']);
    app(CurrentShop::class)->set($this->shop);

    // Tomorrow 10:00–10:30 Rome with Marco, booked now.
    $this->booking = Appointment::factory()->forMember($this->marco)
        ->forCustomer(Customer::factory()->for($this->shop)->create(['first_name' => 'Giulia', 'last_name' => 'Bianchi']))
        ->at('2027-01-05 09:00:00')->create(['service_name' => 'Taglio']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function later(): void
{
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(5));
}

function unavailableUlids(Shop $shop, ShopMember $viewer): array
{
    return UnavailableAppointments::query($shop, $viewer)->pluck('ulid')->all();
}

it('reports bookings overlapping an absence of their member added afterwards', function () {
    later();
    TimeOff::factory()->forMember($this->marco)->create(['starts_at' => '2027-01-04 23:00:00', 'ends_at' => '2027-01-05 23:00:00']);

    $row = UnavailableAppointments::query($this->shop, $this->ownerMember)->sole();
    expect($row->ulid)->toBe($this->booking->ulid)
        ->and((bool) $row->time_off_conflict)->toBeTrue();
});

it('ignores absences of other members, touching ones, cancelled or past bookings and deliberate bookings made later', function () {
    later();
    TimeOff::factory()->forMember($this->ownerMember)->create(['starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 12:00:00']);
    TimeOff::factory()->forMember($this->marco)->create(['starts_at' => '2027-01-05 09:30:00', 'ends_at' => '2027-01-05 11:00:00']); // touches the end
    expect(unavailableUlids($this->shop, $this->ownerMember))->toBe([]);

    $absence = TimeOff::factory()->forMember($this->marco)->create(['starts_at' => '2027-01-06 08:00:00', 'ends_at' => '2027-01-06 18:00:00']);
    later();
    // Booked on purpose inside the absence (manual override, after it was added): not reported.
    Appointment::factory()->forMember($this->marco)->at('2027-01-06 10:00:00')->create();
    $cancelled = Appointment::factory()->forMember($this->marco)->status(AppointmentStatus::CancelledByShop)->at('2027-01-06 11:00:00')->create(['created_at' => '2027-01-01 08:00:00']);
    expect(unavailableUlids($this->shop, $this->ownerMember))->toBe([]);

    // Once over, nothing left to fix.
    TimeOff::factory()->forMember($this->marco)->create(['starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 12:00:00']);
    expect(unavailableUlids($this->shop, $this->ownerMember))->toBe([$this->booking->ulid]);
    CarbonImmutable::setTestNow('2027-01-05 09:31:00');
    expect(unavailableUlids($this->shop, $this->ownerMember))->toBe([])
        ->and($absence->exists && $cancelled->exists)->toBeTrue();
});

it('reports bookings inside a whole-day or time-range closure added afterwards, across DST', function () {
    later();
    Closure::factory()->for($this->shop)->between('2027-01-05', '2027-01-05')->hours('10:15', '12:00')->create();
    expect(unavailableUlids($this->shop, $this->ownerMember))->toBe([$this->booking->ulid]);

    // Summer time: 28/03/2027 10:00 Rome = 08:00 UTC.
    CarbonImmutable::setTestNow('2027-03-20 08:00:00');
    $summer = Appointment::factory()->forMember($this->marco)->at('2027-03-29 08:00:00')->create();
    later();
    Closure::factory()->for($this->shop)->between('2027-03-29', '2027-03-29')->hours('09:00', '10:15')->create();
    Closure::factory()->for($this->shop)->between('2027-03-30', '2027-03-31')->create();
    $wholeDay = Appointment::factory()->forMember($this->ownerMember)->at('2027-03-31 08:00:00')->create(['created_at' => '2027-03-01 08:00:00']);

    expect(unavailableUlids($this->shop, $this->ownerMember))->toBe([$summer->ulid, $wholeDay->ulid])
        ->and(UnavailableAppointments::query($this->shop, $this->ownerMember)->get()->every(fn ($a) => ! $a->time_off_conflict))->toBeTrue();
});

it('shows staff restricted to their calendar only their own, and never another shop\'s', function () {
    later();
    TimeOff::factory()->forMember($this->marco)->create(['starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 12:00:00']);

    $other = Shop::factory()->active()->create();
    app(CurrentShop::class)->runAs($other, function () use ($other) {
        $foreignMember = ShopMember::factory()->for($other)->owner()->create();
        Appointment::factory()->forMember($foreignMember)->at('2027-01-05 09:00:00')->create(['created_at' => '2027-01-01 00:00:00']);
        TimeOff::factory()->forMember($foreignMember)->create(['starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 12:00:00']);
    });

    expect(unavailableUlids($this->shop, $this->marco))->toBe([$this->booking->ulid])
        ->and(unavailableUlids($this->shop, $this->ownerMember))->toBe([$this->booking->ulid])
        ->and(unavailableUlids($this->shop, ShopMember::factory()->for($this->shop)->staff()->create()))->toBe([]);
});

it('shows the banner on every shop page, linking to the appointment on the calendar', function () {
    $this->actingAs($this->owner)->get(route('shop.dashboard', $this->shop))->assertOk()->assertDontSee('data-test="unavailable-appointments"', false);

    later();
    TimeOff::factory()->forMember($this->marco)->create(['starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 12:00:00']);

    foreach (['shop.dashboard', 'shop.calendar.index', 'shop.closures.index', 'shop.requests.index'] as $route) {
        $this->actingAs($this->owner)->get(route($route, $this->shop))
            ->assertOk()
            ->assertSee('data-test="unavailable-appointments"', false)
            ->assertSee(trans_choice('calendar.unavailable.title', 1, ['count' => 1]))
            ->assertSee('Giulia Bianchi')
            ->assertSee(__('calendar.unavailable.reason_time_off', ['member' => 'Marco']))
            ->assertSee(route('shop.calendar.index', ['shop' => $this->shop, 'data' => '2027-01-05', 'appuntamento' => $this->booking->ulid]));
    }

    // Moved away: the banner goes.
    $this->booking->forceFill(['status' => AppointmentStatus::CancelledByShop])->save();
    Livewire::actingAs($this->owner)->test(UnavailableAppointmentsBanner::class, ['shop' => $this->shop])
        ->assertDontSee('Giulia Bianchi');
});

it('warns right away when an absence is added over existing bookings', function () {
    later();

    Livewire::actingAs($this->owner)->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->marco])
        ->set('startDate', '2027-01-05')
        ->call('add')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'error', message: trans_choice('calendar.unavailable.added_warning', 1, ['count' => 1]))
        ->assertDispatched('calendar-refresh');

    Livewire::actingAs($this->owner)->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->marco])
        ->set('startDate', '2027-01-08')
        ->call('add')
        ->assertNotDispatched('toast', type: 'error');
});

it('warns right away when a closure is added over existing bookings', function () {
    later();

    Livewire::actingAs($this->owner)->test(Closures::class, ['shop' => $this->shop])
        ->set('startsOn', '2027-01-05')
        ->set('partial', true)
        ->set('fromTime', '10:00')
        ->set('toTime', '11:00')
        ->call('add')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'error', message: trans_choice('calendar.unavailable.added_warning', 1, ['count' => 1]));
});

it('highlights those appointments on the calendar', function () {
    later();
    TimeOff::factory()->forMember($this->marco)->create(['starts_at' => '2027-01-05 08:00:00', 'ends_at' => '2027-01-05 12:00:00']);
    $fine = Appointment::factory()->forMember($this->ownerMember)->at('2027-01-05 09:00:00')->create();

    $events = null;
    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('events', '2027-01-04', '2027-01-11')
        ->assertReturned(function ($data) use (&$events) {
            $events = collect($data)->keyBy('id');

            return true;
        });

    expect($events[$this->booking->ulid]['classNames'])->toContain('avanti-event-unavailable')
        ->and($events[$this->booking->ulid]['extendedProps']['unavailable'])->toBeTrue()
        ->and($events[$fine->ulid]['classNames'])->not->toContain('avanti-event-unavailable');
});
