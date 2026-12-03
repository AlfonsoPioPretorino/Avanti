<?php

declare(strict_types=1);

use App\Actions\Booking\CancelAppointment;
use App\Actions\Booking\ChangeAppointmentStatus;
use App\Actions\Booking\CreateAppointment;
use App\Domain\Booking\Availability;
use App\Domain\Booking\BookingRuleViolation;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus as S;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentStatusChanged;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\BookingFixtures as F;
use Tests\Support\BookingWorld as W;

beforeEach(function () {
    $this->w = W::create();
    $this->cancel = app(CancelAppointment::class);
    $this->status = app(ChangeAppointmentStatus::class);
    $this->appointment = app(CreateAppointment::class)->handle($this->w->service, $this->w->customer, W::at('10:00'), $this->w->anna, AppointmentSource::Online, $this->w->user);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function ruleReason(callable $callback): string
{
    try {
        $callback();
    } catch (BookingRuleViolation $e) {
        return $e->reason;
    }

    throw new RuntimeException('BookingRuleViolation was not thrown.');
}

function noShows(W $w): int
{
    return (int) DB::table('customers')->where('id', $w->customer->id)->value('no_show_count');
}

it('cancels by customer, frees the slot, writes history and dispatches an event', function () {
    Event::fake([AppointmentCancelled::class]);
    $w = $this->w;
    $slotsBefore = F::localStarts(app(Availability::class)->slotsForDay($w->shop, $w->service, $w->anna, W::DAY));

    $cancelled = $this->cancel->handle($this->appointment, $w->user, byCustomer: true, reason: ' Imprevisto ');

    expect($cancelled->status)->toBe(S::CancelledByCustomer)
        ->and($cancelled->fresh()->cancellation_reason)->toBe('Imprevisto')
        ->and($slotsBefore)->not->toContain('10:00')
        ->and(F::localStarts(app(Availability::class)->slotsForDay($w->shop, $w->service, $w->anna, W::DAY)))->toContain('10:00');

    $history = $cancelled->statusChanges()->get()->last();
    expect($history->from_status)->toBe(S::Confirmed)
        ->and($history->to_status)->toBe(S::CancelledByCustomer)
        ->and($history->reason)->toBe('Imprevisto')
        ->and($history->changed_by_user_id)->toBe($w->user->id);

    Event::assertDispatched(AppointmentCancelled::class, fn ($e) => $e->appointment->is($cancelled));
});

it('cancels by shop at any time, customers only before the notice period', function () {
    CarbonImmutable::setTestNow(W::at('2027-01-10 12:00'));

    expect(ruleReason(fn () => $this->cancel->handle($this->appointment, null, true)))->toBe(BookingRuleViolation::NOTICE_PERIOD_PASSED)
        ->and($this->cancel->handle($this->appointment, null, false)->status)->toBe(S::CancelledByShop);
});

it('cannot cancel twice or cancel finished appointments', function () {
    $this->cancel->handle($this->appointment, null, false);

    expect(ruleReason(fn () => $this->cancel->handle($this->appointment, null, false)))->toBe(BookingRuleViolation::NOT_ACTIVE);
});

it('re-reads the status under lock (stale model)', function () {
    $stale = Appointment::query()->find($this->appointment->id);
    $this->cancel->handle($this->appointment, null, false);

    expect($stale->status)->toBe(S::Confirmed)
        ->and(ruleReason(fn () => $this->cancel->handle($stale, null, true)))->toBe(BookingRuleViolation::NOT_ACTIVE);
});

it('confirms a pending appointment', function () {
    Event::fake([AppointmentStatusChanged::class]);
    $w = W::create(['auto_confirm' => false]);
    $pending = app(CreateAppointment::class)->handle($w->service, $w->customer, W::at('10:00'), $w->anna, AppointmentSource::Online, $w->user);

    $confirmed = $this->status->handle($pending, S::Confirmed, $w->user);

    expect($confirmed->status)->toBe(S::Confirmed)
        ->and($confirmed->statusChanges()->get()->pluck('to_status')->all())->toBe([S::Pending, S::Confirmed]);
    Event::assertDispatched(AppointmentStatusChanged::class, fn ($e) => $e->from === S::Pending && $e->appointment->status === S::Confirmed);
});

it('completes or marks no-show only after the start', function () {
    expect(ruleReason(fn () => $this->status->handle($this->appointment, S::Completed, null)))->toBe(BookingRuleViolation::NOT_STARTED_YET)
        ->and(ruleReason(fn () => $this->status->handle($this->appointment, S::NoShow, null)))->toBe(BookingRuleViolation::NOT_STARTED_YET);

    CarbonImmutable::setTestNow(W::at('10:00'));
    expect($this->status->handle($this->appointment, S::Completed, null)->status)->toBe(S::Completed);
});

it('counts no-shows and reverts them, never below zero', function () {
    CarbonImmutable::setTestNow(W::at('11:00'));

    $this->status->handle($this->appointment, S::NoShow, null, 'Non si è presentato');
    expect(noShows($this->w))->toBe(1)
        ->and($this->appointment->statusChanges()->get()->last()->reason)->toBe('Non si è presentato');

    $this->status->handle($this->appointment, S::Completed, null);
    expect(noShows($this->w))->toBe(0)
        ->and($this->appointment->status)->toBe(S::Completed);

    // Counter already at 0 (e.g. edited): stays at 0.
    $other = Appointment::factory()->forMember($this->w->anna)->forService($this->w->service)->forCustomer($this->w->customer)->at(W::at('09:00'))->status(S::NoShow)->create();
    $this->status->handle($other, S::Completed, null);
    expect(noShows($this->w))->toBe(0);
});

it('rejects transitions not allowed by the state machine', function () {
    CarbonImmutable::setTestNow(W::at('11:00'));
    $this->status->handle($this->appointment, S::Completed, null);

    expect(ruleReason(fn () => $this->status->handle($this->appointment, S::Confirmed, null)))->toBe(BookingRuleViolation::INVALID_TRANSITION)
        ->and(ruleReason(fn () => $this->status->handle($this->appointment, S::NoShow, null)))->toBe(BookingRuleViolation::INVALID_TRANSITION)
        ->and(ruleReason(fn () => $this->status->handle($this->appointment, S::Pending, null)))->toBe(BookingRuleViolation::INVALID_TRANSITION);
});

it('sends cancellations through CancelAppointment', function () {
    expect(ruleReason(fn () => $this->status->handle($this->appointment, S::CancelledByShop, null)))->toBe(BookingRuleViolation::INVALID_TRANSITION)
        ->and(ruleReason(fn () => $this->status->handle($this->appointment, S::CancelledByCustomer, null)))->toBe(BookingRuleViolation::INVALID_TRANSITION)
        ->and($this->appointment->fresh()->status)->toBe(S::Confirmed);
});

it('keeps a full history trail', function () {
    CarbonImmutable::setTestNow(W::at('11:00'));
    $this->status->handle($this->appointment, S::NoShow, null);
    $this->status->handle($this->appointment, S::Completed, null);

    $trail = $this->appointment->statusChanges()->get()->map(fn ($c) => [$c->from_status?->value, $c->to_status->value])->all();

    expect($trail)->toBe([[null, 'confirmed'], ['confirmed', 'no_show'], ['no_show', 'completed']]);
});
