<?php

declare(strict_types=1);

use App\Actions\Booking\CreateAppointment;
use App\Domain\Booking\AvailabilityConflict as C;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentBooked;
use App\Models\Appointment;
use App\Models\Closure;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\BookingWorld as W;

beforeEach(function () {
    $this->w = W::create();
    $this->action = app(CreateAppointment::class);
    $this->owner = ShopMember::factory()->for($this->w->shop)->owner()->create()->user;
});

afterEach(fn () => CarbonImmutable::setTestNow());

function bookOnline(W $w, string $time, ?ShopMember $member = null, ?Customer $customer = null): Appointment
{
    return app(CreateAppointment::class)->handle($w->service, $customer ?? $w->customer, W::at($time), $member, AppointmentSource::Online, $w->user);
}

/**
 * @param  array<string, mixed>  $options
 */
function bookManual(W $w, string $time, ShopMember $member, array $options = []): Appointment
{
    return app(CreateAppointment::class)->handle(
        $w->service, $w->customer, W::at($time), $member, AppointmentSource::Manual, null,
        overrideAvailability: $options['override'] ?? false,
        allowDoubleBooking: $options['double'] ?? false,
    );
}

function slotErrorOf(callable $callback): array
{
    try {
        $callback();
    } catch (SlotNoLongerAvailable $e) {
        return $e->conflicts;
    }

    throw new RuntimeException('SlotNoLongerAvailable was not thrown.');
}

function violationOf(callable $callback): string
{
    try {
        $callback();
    } catch (BookingRuleViolation $e) {
        return $e->reason;
    }

    throw new RuntimeException('BookingRuleViolation was not thrown.');
}

it('books online with snapshots, buffers, history and an event', function () {
    Event::fake([AppointmentBooked::class]);
    $w = $this->w;

    $appointment = $this->action->handle($w->service, $w->customer, W::at('10:00'), $w->anna, AppointmentSource::Online, $w->user, '  Prima volta  ', null);

    $row = DB::table('appointments')->where('id', $appointment->id)->first();
    expect($row->starts_at)->toBe('2027-01-11 09:00:00')
        ->and($row->ends_at)->toBe('2027-01-11 09:30:00')
        ->and($row->blocked_starts_at)->toBe('2027-01-11 09:00:00')
        ->and($row->blocked_ends_at)->toBe('2027-01-11 09:40:00')
        ->and($row->status)->toBe('confirmed')
        ->and($row->source)->toBe('online')
        ->and($row->shop_id)->toBe($w->shop->id)
        ->and($row->shop_member_id)->toBe($w->anna->id)
        ->and($row->service_name)->toBe('Taglio')
        ->and($row->price_cents)->toBe(2500)
        ->and($row->vat_rate)->toBe('22.00')
        ->and($row->duration_minutes)->toBe(30)
        ->and($row->customer_note)->toBe('Prima volta')
        ->and($row->created_by_user_id)->toBe($w->user->id)
        ->and($appointment->ulid)->not->toBeEmpty();

    $history = $appointment->statusChanges()->get();
    expect($history)->toHaveCount(1)
        ->and($history[0]->from_status)->toBeNull()
        ->and($history[0]->to_status)->toBe(AppointmentStatus::Confirmed)
        ->and($history[0]->changed_by_user_id)->toBe($w->user->id)
        ->and($history[0]->shop_id)->toBe($w->shop->id);

    Event::assertDispatched(AppointmentBooked::class, fn ($e) => $e->appointment->is($appointment));
});

it('keeps the snapshot when the service changes later', function () {
    $w = $this->w;
    $appointment = bookOnline($w, '10:00', $w->anna);
    $w->service->update(['name' => 'Taglio deluxe', 'price_cents' => 9900]);

    expect($appointment->fresh()->service_name)->toBe('Taglio')->and($appointment->fresh()->price_cents)->toBe(2500);
});

it('creates pending online bookings when auto-confirm is off, manual ones always confirmed', function () {
    $w = W::create(['auto_confirm' => false]);

    expect(bookOnline($w, '10:00', $w->anna)->status)->toBe(AppointmentStatus::Pending)
        ->and(bookManual($w, '11:00', $w->anna)->status)->toBe(AppointmentStatus::Confirmed)
        ->and(bookManual($w, '12:00', $w->anna)->source)->toBe(AppointmentSource::Manual);
});

it('requires a verified registered customer online', function () {
    $w = $this->w;
    $unverified = Customer::factory()->for($w->shop)->forUser(User::factory()->unverified()->create())->create();
    $guest = Customer::factory()->for($w->shop)->create();

    expect(violationOf(fn () => bookOnline($w, '10:00', $w->anna, $unverified)))->toBe(BookingRuleViolation::UNVERIFIED_CUSTOMER)
        ->and(violationOf(fn () => bookOnline($w, '10:00', $w->anna, $guest)))->toBe(BookingRuleViolation::UNVERIFIED_CUSTOMER);

    // The shop can book guests manually.
    expect($this->action->handle($w->service, $guest, W::at('10:00'), $w->anna, AppointmentSource::Manual, $this->owner)->exists)->toBeTrue();
});

it('limits active future bookings per customer online', function () {
    $w = $this->w;
    bookOnline($w, '10:00', $w->anna);
    bookOnline($w, '11:00', $w->anna);
    $third = bookOnline($w, '12:00', $w->anna);

    expect(violationOf(fn () => bookOnline($w, '13:00', $w->anna)))->toBe(BookingRuleViolation::TOO_MANY_FUTURE_BOOKINGS);

    // Cancelled and past appointments don't count; manual bookings are not limited.
    DB::table('appointments')->where('id', $third->id)->update(['status' => 'cancelled_by_customer']);
    expect(bookOnline($w, '13:00', $w->anna)->exists)->toBeTrue()
        ->and(bookManual($w, '14:00', $w->anna)->exists)->toBeTrue();
});

it('rejects members not eligible for online booking', function () {
    $w = $this->w;
    $unassigned = ShopMember::factory()->for($w->shop)->create();
    $notBookable = ShopMember::factory()->for($w->shop)->create(['is_bookable' => false]);
    $inactive = ShopMember::factory()->for($w->shop)->inactive()->create();
    $w->assign($notBookable);
    $w->assign($inactive);

    foreach ([$unassigned, $notBookable, $inactive] as $member) {
        expect(violationOf(fn () => bookOnline($w, '10:00', $member)))->toBe(BookingRuleViolation::STAFF_NOT_ELIGIBLE);
    }

    // Manual bookings may use any ACTIVE member, even one not assigned to the service.
    expect(bookManual($w, '10:00', $unassigned)->shop_member_id)->toBe($unassigned->id)
        ->and(violationOf(fn () => bookManual($w, '10:00', $inactive)))->toBe(BookingRuleViolation::STAFF_NOT_ELIGIBLE);
});

it('refuses rows of another shop', function () {
    $w = $this->w;
    $other = W::create();

    expect(violationOf(fn () => $this->action->handle($w->service, $other->customer, W::at('10:00'), $w->anna, AppointmentSource::Manual, null)))->toBe(BookingRuleViolation::WRONG_SHOP)
        ->and(violationOf(fn () => $this->action->handle($w->service, $w->customer, W::at('10:00'), $other->anna, AppointmentSource::Manual, null)))->toBe(BookingRuleViolation::WRONG_SHOP)
        ->and(violationOf(fn () => $this->action->handle($other->service, $w->customer, W::at('10:00'), $w->anna, AppointmentSource::Online, $w->user)))->toBe(BookingRuleViolation::WRONG_SHOP)
        ->and(Appointment::query()->count())->toBe(0);
});

it('refuses inactive or deleted services', function () {
    $w = $this->w;
    $w->service->update(['is_active' => false]);
    expect(violationOf(fn () => bookManual($w, '10:00', $w->anna)))->toBe(BookingRuleViolation::SERVICE_UNAVAILABLE);

    $w->service->update(['is_active' => true]);
    $w->service->delete();
    expect(violationOf(fn () => bookOnline($w, '10:00', $w->anna)))->toBe(BookingRuleViolation::SERVICE_UNAVAILABLE);
});

it('enforces lead time, horizon, opening hours, closures and time off online', function () {
    $w = $this->w;
    Closure::factory()->for($w->shop)->between('2027-01-12', '2027-01-12')->create();
    TimeOff::factory()->forMember($w->anna)->create(['starts_at' => W::at('15:00'), 'ends_at' => W::at('16:00')]);

    expect(slotErrorOf(fn () => bookOnline($w, '2027-01-04 09:30', $w->anna)))->toBe([C::LeadTime])
        ->and(slotErrorOf(fn () => bookOnline($w, '2027-01-04 08:00', $w->anna)))->toBe([C::Past, C::OutsideOpeningHours, C::OutsideWorkingHours])
        ->and(slotErrorOf(fn () => bookOnline($w, '2027-03-15 10:00', $w->anna)))->toBe([C::BeyondHorizon])
        ->and(slotErrorOf(fn () => bookOnline($w, '2027-01-12 10:00', $w->anna)))->toBe([C::Closure])
        ->and(slotErrorOf(fn () => bookOnline($w, '15:30', $w->anna)))->toBe([C::TimeOff])
        ->and(slotErrorOf(fn () => bookOnline($w, '17:30', $w->anna)))->toBe([C::OutsideOpeningHours, C::OutsideWorkingHours])
        ->and(Appointment::query()->count())->toBe(0);
});

it('never double-books online', function () {
    $w = $this->w;
    bookOnline($w, '10:00', $w->anna);
    $other = Customer::factory()->for($w->shop)->forUser()->create();

    // 10:00 + 30 + 10 buffer blocks until 10:40.
    expect(slotErrorOf(fn () => bookOnline($w, '10:30', $w->anna, $other)))->toBe([C::Overlap])
        ->and(bookOnline($w, '10:40', $w->anna, $other)->exists)->toBeTrue();
});

it('assigns "anyone" to the fairest free member', function () {
    $w = $this->w;
    // Anna (sort 1) wins the tie, then Bruno has fewer appointments that day.
    $first = bookOnline($w, '10:00');
    $second = bookOnline($w, '11:00');

    expect($first->shop_member_id)->toBe($w->anna->id)
        ->and($second->shop_member_id)->toBe($w->bruno->id);
});

it('falls back to the next member when the preferred one is busy', function () {
    $w = $this->w;
    Appointment::factory()->forMember($w->anna)->forService($w->service)->at(W::at('10:00'))->create();
    Appointment::factory()->forMember($w->anna)->forService($w->service)->at(W::at('2027-01-12 10:00'))->create();
    Appointment::factory()->forMember($w->bruno)->forService($w->service)->at(W::at('14:00'))->create();
    Appointment::factory()->forMember($w->bruno)->forService($w->service)->at(W::at('15:00'))->create();

    // Fair order for that day: Anna (1 appointment) before Bruno (2), but Anna is busy at 10:00.
    expect(bookOnline($w, '10:00')->shop_member_id)->toBe($w->bruno->id);
});

it('throws when nobody can take "anyone"', function () {
    $w = $this->w;
    foreach ([$w->anna, $w->bruno] as $member) {
        Appointment::factory()->forMember($member)->forService($w->service)->forCustomer($w->customer)->at(W::at('10:00'))->create();
    }

    expect(slotErrorOf(fn () => bookOnline($w, '10:00')))->toBe([C::Overlap]);

    $w->service->staff()->detach();
    expect(slotErrorOf(fn () => bookOnline($w, '12:00')))->toBe([]);
});

it('checks manual bookings against working hours, and overrides skip all but overlap', function () {
    $w = $this->w;
    TimeOff::factory()->forMember($w->anna)->create(['starts_at' => W::at('15:00'), 'ends_at' => W::at('16:00')]);
    Closure::factory()->for($w->shop)->between('2027-01-12', '2027-01-12')->create();

    // No lead time for the shop.
    expect(bookManual($w, '2027-01-04 09:15', $w->anna)->exists)->toBeTrue();

    expect(slotErrorOf(fn () => bookManual($w, '19:00', $w->anna)))->toBe([C::OutsideWorkingHours])
        ->and(slotErrorOf(fn () => bookManual($w, '15:30', $w->anna)))->toBe([C::TimeOff])
        ->and(slotErrorOf(fn () => bookManual($w, '2027-01-12 10:00', $w->anna)))->toBe([C::Closure])
        ->and(slotErrorOf(fn () => bookManual($w, '2027-01-04 08:00', $w->anna)))->toBe([C::Past, C::OutsideWorkingHours]);

    foreach (['19:00', '15:30', '2027-01-12 10:00', '2027-01-04 08:00'] as $time) {
        expect(bookManual($w, $time, $w->anna, ['override' => true])->exists)->toBeTrue();
    }
});

it('never skips the overlap check without an explicit double-booking confirmation', function () {
    $w = $this->w;
    bookManual($w, '10:00', $w->anna);

    expect(slotErrorOf(fn () => bookManual($w, '10:15', $w->anna, ['override' => true])))->toBe([C::Overlap]);

    $double = bookManual($w, '10:15', $w->anna, ['double' => true]);
    expect($double->exists)->toBeTrue()
        ->and(Appointment::query()->where('shop_member_id', $w->anna->id)->count())->toBe(2);
});

it('ignores override flags for online bookings', function () {
    $w = $this->w;
    bookOnline($w, '10:00', $w->anna);
    $other = Customer::factory()->for($w->shop)->forUser()->create();

    expect(slotErrorOf(fn () => $this->action->handle($w->service, $other, W::at('10:15'), $w->anna, AppointmentSource::Online, null, overrideAvailability: true, allowDoubleBooking: true)))
        ->toBe([C::Overlap]);
});

it('never lets an appointment span midnight, even with override', function () {
    $w = $this->w;

    expect(slotErrorOf(fn () => bookManual($w, '23:45', $w->anna, ['override' => true])))->toBe([C::SpansMidnight]);
});

it('requires a member for manual bookings', function () {
    $w = $this->w;

    $this->action->handle($w->service, $w->customer, W::at('10:00'), null, AppointmentSource::Manual, null);
})->throws(InvalidArgumentException::class);

it('re-checks overlap AFTER locking the member row', function () {
    $w = $this->w;
    $inserted = false;

    // Simulates a concurrent booking committed while we were waiting for the member lock.
    DB::listen(function ($query) use ($w, &$inserted) {
        if (! $inserted && str_contains($query->sql, '`shop_members`') && str_contains($query->sql, 'for update')) {
            $inserted = true;
            Appointment::factory()->forMember($w->anna)->forService($w->service)->forCustomer($w->customer)->at(W::at('10:00'))->create();
        }
    });

    expect(slotErrorOf(fn () => bookOnline($w, '10:00', $w->anna)))->toBe([C::Overlap])
        ->and($inserted)->toBeTrue();
});

it('locks the customer row before the member row', function () {
    $w = $this->w;
    DB::enableQueryLog();
    bookOnline($w, '10:00', $w->anna);

    $locks = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'for update'))->values();

    expect($locks)->toHaveCount(2)
        ->and($locks[0])->toContain('`customers`')
        ->and($locks[1])->toContain('`shop_members`');
});

it('works with a current shop context and refuses to leak into another one', function () {
    $w = $this->w;
    $other = Shop::factory()->create();

    $appointment = app(CurrentShop::class)->runAs($w->shop, fn () => bookOnline($w, '10:00', $w->anna));
    expect($appointment->shop_id)->toBe($w->shop->id);

    // Even when the current shop is another tenant, the action works on the service's own shop.
    $second = app(CurrentShop::class)->runAs($other, fn () => bookManual($w, '11:00', $w->anna));
    expect($second->shop_id)->toBe($w->shop->id)
        ->and(app(CurrentShop::class)->get())->toBeNull();
});

it('creates appointments for services with buffers before', function () {
    $w = $this->w;
    $service = Service::factory()->for($w->shop)->create(['duration_minutes' => 45, 'buffer_before_minutes' => 15, 'buffer_after_minutes' => 0]);
    $w->assign($w->anna, $service);

    // 09:00 would need 08:45: outside opening hours.
    expect(slotErrorOf(fn () => $this->action->handle($service, $w->customer, W::at('09:00'), $w->anna, AppointmentSource::Online, null)))->toBe([C::OutsideOpeningHours, C::OutsideWorkingHours]);

    $appointment = $this->action->handle($service, $w->customer, W::at('09:15'), $w->anna, AppointmentSource::Online, null);
    expect($appointment->blocked_starts_at->equalTo(W::at('09:00')))->toBeTrue()
        ->and($appointment->blocked_ends_at->equalTo(W::at('10:00')))->toBeTrue();
});
