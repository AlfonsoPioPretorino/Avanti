<?php

declare(strict_types=1);

use App\Actions\Booking\CancelAppointment;
use App\Actions\Booking\CreateAppointment;
use App\Actions\Booking\RescheduleAppointment;
use App\Domain\Booking\AvailabilityConflict as C;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentRescheduled;
use App\Models\Appointment;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\BookingWorld as W;

beforeEach(function () {
    $this->w = W::create();
    $this->reschedule = app(RescheduleAppointment::class);
    $this->appointment = app(CreateAppointment::class)->handle($this->w->service, $this->w->customer, W::at('10:00'), $this->w->anna, AppointmentSource::Online, $this->w->user);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function rescheduleReason(callable $callback): string
{
    try {
        $callback();
    } catch (BookingRuleViolation $e) {
        return $e->reason;
    }

    throw new RuntimeException('BookingRuleViolation was not thrown.');
}

/**
 * @return list<C>
 */
function rescheduleConflicts(callable $callback): array
{
    try {
        $callback();
    } catch (SlotNoLongerAvailable $e) {
        return $e->conflicts;
    }

    throw new RuntimeException('SlotNoLongerAvailable was not thrown.');
}

it('moves an appointment, keeps its buffers, writes history and dispatches an event', function () {
    Event::fake([AppointmentRescheduled::class]);
    $w = $this->w;

    $moved = $this->reschedule->handle($this->appointment, W::at('14:00'), null, $w->user, byCustomer: true);

    $row = DB::table('appointments')->where('id', $moved->id)->first();
    expect($row->starts_at)->toBe('2027-01-11 13:00:00')
        ->and($row->ends_at)->toBe('2027-01-11 13:30:00')
        ->and($row->blocked_starts_at)->toBe('2027-01-11 13:00:00')
        ->and($row->blocked_ends_at)->toBe('2027-01-11 13:40:00')
        ->and($row->shop_member_id)->toBe($w->anna->id);

    $history = $moved->statusChanges()->get()->last();
    expect($history->isReschedule())->toBeTrue()
        ->and($history->from_status)->toBe(AppointmentStatus::Confirmed)
        ->and($history->to_status)->toBe(AppointmentStatus::Confirmed)
        ->and($history->old_starts_at->equalTo(W::at('10:00')))->toBeTrue()
        ->and($history->new_starts_at->equalTo(W::at('14:00')))->toBeTrue()
        ->and($history->changed_by_user_id)->toBe($w->user->id);

    Event::assertDispatched(AppointmentRescheduled::class, fn ($e) => $e->appointment->is($moved)
        && $e->previousStartsAt->equalTo(W::at('10:00')) && $e->previousMemberId === $w->anna->id && $e->byCustomer);
});

it('ignores the appointment itself when moving it slightly', function () {
    $moved = $this->reschedule->handle($this->appointment, W::at('10:15'), null, null);

    expect($moved->starts_at->equalTo(W::at('10:15')))->toBeTrue();
});

it('refuses to overlap other appointments', function () {
    $w = $this->w;
    Appointment::factory()->forMember($w->anna)->forService($w->service)->at(W::at('12:00'))->create();

    expect(rescheduleConflicts(fn () => $this->reschedule->handle($this->appointment, W::at('11:45'), null, null)))->toBe([C::Overlap])
        ->and(rescheduleConflicts(fn () => $this->reschedule->handle($this->appointment, W::at('11:45'), null, null, overrideAvailability: true)))->toBe([C::Overlap])
        ->and($this->reschedule->handle($this->appointment, W::at('11:45'), null, null, allowDoubleBooking: true)->starts_at->equalTo(W::at('11:45')))->toBeTrue();
});

it('applies online rules for customers and working hours for the shop', function () {
    $w = $this->w;

    expect(rescheduleConflicts(fn () => $this->reschedule->handle($this->appointment, W::at('2027-03-15 10:00'), null, $w->user, byCustomer: true)))->toBe([C::BeyondHorizon])
        ->and(rescheduleConflicts(fn () => $this->reschedule->handle($this->appointment, W::at('18:00'), null, null)))->toBe([C::OutsideWorkingHours])
        ->and($this->reschedule->handle($this->appointment, W::at('18:00'), null, null, overrideAvailability: true)->starts_at->equalTo(W::at('18:00')))->toBeTrue()
        ->and($this->reschedule->handle($this->appointment, W::at('2027-03-15 10:00'), null, null)->starts_at->equalTo(W::at('2027-03-15 10:00')))->toBeTrue();
});

it('lets customers reschedule only before the notice period', function () {
    $w = $this->w;
    CarbonImmutable::setTestNow(W::at('2027-01-10 10:00')); // exactly 24 h before: still allowed
    expect($this->reschedule->handle($this->appointment, W::at('15:00'), null, $w->user, byCustomer: true)->exists)->toBeTrue();

    CarbonImmutable::setTestNow(W::at('2027-01-10 15:01'));
    expect(rescheduleReason(fn () => $this->reschedule->handle($this->appointment, W::at('16:00'), null, $w->user, byCustomer: true)))->toBe(BookingRuleViolation::NOTICE_PERIOD_PASSED)
        // The shop can still move it.
        ->and($this->reschedule->handle($this->appointment, W::at('16:00'), null, null)->starts_at->equalTo(W::at('16:00')))->toBeTrue();
});

it('only moves active appointments', function () {
    app(CancelAppointment::class)->handle($this->appointment, null, false);

    expect(rescheduleReason(fn () => $this->reschedule->handle($this->appointment, W::at('15:00'), null, null)))->toBe(BookingRuleViolation::NOT_ACTIVE);
});

it('resizes for the shop with valid durations only', function () {
    $resized = $this->reschedule->handle($this->appointment, W::at('10:00'), null, null, durationMinutes: 60);

    expect($resized->duration_minutes)->toBe(60)
        ->and($resized->ends_at->equalTo(W::at('11:00')))->toBeTrue()
        ->and($resized->blocked_ends_at->equalTo(W::at('11:10')))->toBeTrue();

    foreach ([0, 3, 7, 485, 600] as $invalid) {
        expect(rescheduleReason(fn () => $this->reschedule->handle($this->appointment, W::at('10:00'), null, null, durationMinutes: $invalid)))->toBe(BookingRuleViolation::INVALID_DURATION);
    }

    expect(rescheduleReason(fn () => $this->reschedule->handle($this->appointment, W::at('10:00'), null, $this->w->user, byCustomer: true, durationMinutes: 45)))->toBe(BookingRuleViolation::INVALID_DURATION);
});

it('reassigns to another member', function () {
    $w = $this->w;

    $moved = $this->reschedule->handle($this->appointment, W::at('10:00'), $w->bruno, null);

    expect($moved->shop_member_id)->toBe($w->bruno->id);
});

it('checks the eligibility of the new member', function () {
    $w = $this->w;
    $unassigned = ShopMember::factory()->for($w->shop)->create();
    $inactive = ShopMember::factory()->for($w->shop)->inactive()->create();
    $foreign = W::create()->anna;

    expect(rescheduleReason(fn () => $this->reschedule->handle($this->appointment, W::at('10:00'), $unassigned, $w->user, byCustomer: true)))->toBe(BookingRuleViolation::STAFF_NOT_ELIGIBLE)
        ->and(rescheduleReason(fn () => $this->reschedule->handle($this->appointment, W::at('10:00'), $inactive, null)))->toBe(BookingRuleViolation::STAFF_NOT_ELIGIBLE)
        ->and(rescheduleReason(fn () => $this->reschedule->handle($this->appointment, W::at('10:00'), $foreign, null)))->toBe(BookingRuleViolation::WRONG_SHOP)
        ->and($this->reschedule->handle($this->appointment, W::at('10:00'), $unassigned, null)->shop_member_id)->toBe($unassigned->id);
});

it('locks customer, member and appointment in that order', function () {
    DB::enableQueryLog();
    $this->reschedule->handle($this->appointment, W::at('15:00'), null, null);

    $locks = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'for update'))->values();

    expect($locks)->toHaveCount(3)
        ->and($locks[0])->toContain('`customers`')
        ->and($locks[1])->toContain('`shop_members`')
        ->and($locks[2])->toContain('`appointments`');
});
