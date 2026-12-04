<?php

declare(strict_types=1);

use App\Domain\Booking\Availability;
use App\Domain\CustomerBooking\SlotOption;
use App\Enums\AppointmentStatus;
use App\Livewire\Account\Appointments\AppointmentIndex;
use App\Livewire\Account\Appointments\AppointmentShow;
use App\Models\Appointment;
use App\Models\AppointmentStatusChange;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Support\IcsCalendar;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\BookingWorld;

beforeEach(function () {
    $this->world = BookingWorld::create();
    $this->world->shop->forceFill(['name' => 'Barberia Roma', 'is_published' => true, 'phone' => '+390612345678', 'address_line' => 'Via Roma 1', 'postal_code' => '00100', 'city' => 'Roma', 'province' => 'RM'])->save();
    $this->shop = $this->world->shop;
    $this->user = $this->world->user;
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** An appointment of the world's customer with Anna at a Rome wall-clock time ("H:i" on the target day or "Y-m-d H:i"). */
function myAppointment(object $test, string $at, AppointmentStatus $status = AppointmentStatus::Confirmed, ?ShopMember $member = null): Appointment
{
    return Appointment::factory()
        ->forService($test->world->service)
        ->forMember($member ?? $test->world->anna)
        ->forCustomer($test->world->customer)
        ->status($status)
        ->at(BookingWorld::at($at), 30, 0, 10)
        ->create();
}

describe('access', function () {
    it('needs a verified login', function () {
        $appointment = myAppointment($this, '10:00');

        $this->get(route('account.appointments.index'))->assertRedirect(route('login'));
        $this->get(route('account.appointments.show', $appointment))->assertRedirect(route('login'));
        $this->get(route('account.appointments.ics', $appointment))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('account.appointments.index'))->assertRedirect(route('verification.notice'));
    });

    it('is 404 for other users\' appointments and unknown ulids', function () {
        $appointment = myAppointment($this, '10:00');
        $stranger = User::factory()->create();
        Customer::factory()->for($this->shop)->forUser($stranger)->create();

        $this->actingAs($stranger)->get(route('account.appointments.show', $appointment))->assertNotFound();
        $this->actingAs($stranger)->get(route('account.appointments.ics', $appointment))->assertNotFound();
        $this->actingAs($this->user)->get('/account/appuntamenti/01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();

        Livewire::actingAs($stranger)->test(AppointmentShow::class, ['appointment' => $appointment])->assertNotFound();
    });

    it('links "I miei appuntamenti" from the account navigation', function () {
        $this->actingAs($this->user)->get(route('account.profile'))
            ->assertSee(route('account.appointments.index'), false)
            ->assertSee(__('appointments.nav'));
    });
});

describe('list', function () {
    it('splits upcoming and past/cancelled appointments across shops', function () {
        $soon = myAppointment($this, '2027-01-05 10:00', AppointmentStatus::Pending);
        $later = myAppointment($this, '10:00');
        $past = myAppointment($this, '2027-01-02 10:00', AppointmentStatus::Completed);
        $cancelled = myAppointment($this, '2027-01-12 10:00', AppointmentStatus::CancelledByCustomer);
        $startedNotClosed = myAppointment($this, '2027-01-04 08:30');

        $otherShop = Shop::factory()->published()->create(['name' => 'Altro Salone']);
        $otherProfile = Customer::factory()->for($otherShop)->forUser($this->user)->create();
        $elsewhere = Appointment::factory()->for($otherShop)->forCustomer($otherProfile)->at(BookingWorld::at('2027-01-20 10:00'))->create();

        $stranger = Customer::factory()->for($this->shop)->forUser(User::factory()->create())->create();
        Appointment::factory()->forService($this->world->service)->forMember($this->world->bruno)->forCustomer($stranger)
            ->state(['service_name' => 'Segreto'])->at(BookingWorld::at('11:00'))->create();
        Appointment::factory()->forService($this->world->service)->forMember($this->world->bruno)
            ->state(['service_name' => 'Ospite'])->at(BookingWorld::at('12:00'))->create();

        $component = Livewire::actingAs($this->user)->test(AppointmentIndex::class)
            ->assertDontSee(['Segreto', 'Ospite'])
            ->assertSee(['Altro Salone', 'lun 11/01/2027', '10:00', 'Da confermare', 'Annullato dal cliente']);

        expect($component->viewData('upcoming')->pluck('id')->all())->toBe([$soon->id, $later->id, $elsewhere->id])
            ->and($component->viewData('history')->pluck('id')->all())->toBe([$cancelled->id, $startedNotClosed->id, $past->id]);

        // A week later the Monday appointment is history.
        CarbonImmutable::setTestNow('2027-01-11 12:00:00');
        $component = Livewire::actingAs($this->user)->test(AppointmentIndex::class);
        expect($component->viewData('upcoming')->pluck('id')->all())->toBe([$elsewhere->id]);
    });

    it('shows a friendly empty state', function () {
        Livewire::actingAs($this->user)->test(AppointmentIndex::class)
            ->assertSee([__('appointments.index.no_upcoming'), __('appointments.index.no_history')]);
    });
});

describe('detail', function () {
    it('shows shop, service snapshot, staff, local time, status, price, note and phone', function () {
        $appointment = myAppointment($this, '10:00');
        $appointment->forceFill(['customer_note' => 'Arrivo in bici', 'service_name' => 'Taglio (vecchio nome)'])->save();

        $this->actingAs($this->user)->get(route('account.appointments.show', $appointment))
            ->assertOk()
            ->assertSee([$this->shop->name, 'Taglio (vecchio nome)', 'Anna', 'lunedì 11 gennaio 2027', 'alle 10:00', '30 min', '€ 25,00',
                'Confermato', 'Arrivo in bici', '+39 06 1234 5678', 'Via Roma 1, 00100 Roma (RM)'])
            ->assertSee(route('account.appointments.ics', $appointment), false)
            ->assertSee(__('appointments.actions.reschedule'))
            ->assertSee(__('appointments.actions.cancel'));
    });

    it('offers no changes once the notice period has passed, only the shop phone', function () {
        $appointment = myAppointment($this, '10:00');
        CarbonImmutable::setTestNow(BookingWorld::at('2027-01-10 10:01'));

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->assertSee([__('appointments.show.contact_shop'), '+39 06 1234 5678'])
            ->assertDontSee(__('appointments.actions.reschedule'))
            ->assertDontSee(__('appointments.actions.cancel'));
    });

    it('allows changes exactly until starts_at − notice', function () {
        $appointment = myAppointment($this, '10:00');
        CarbonImmutable::setTestNow(BookingWorld::at('2027-01-10 10:00'));

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->assertSee(__('appointments.actions.cancel'))
            ->call('cancel')
            ->assertHasNoErrors();

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::CancelledByCustomer);
    });
});

describe('cancel', function () {
    it('cancels within the notice period, with an optional reason', function () {
        $appointment = myAppointment($this, '10:00');

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->set('cancelReason', 'Imprevisto')
            ->call('cancel')
            ->assertHasNoErrors()
            ->assertDispatched('toast')
            ->assertSee('Annullato dal cliente');

        $appointment->refresh();
        expect($appointment->status)->toBe(AppointmentStatus::CancelledByCustomer)
            ->and($appointment->cancellation_reason)->toBe('Imprevisto')
            ->and(AppointmentStatusChange::query()->where('appointment_id', $appointment->id)->latest('id')->first()->to_status)->toBe(AppointmentStatus::CancelledByCustomer);
    });

    it('refuses after the notice period', function () {
        $appointment = myAppointment($this, '10:00');
        $component = Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment]);
        CarbonImmutable::setTestNow(BookingWorld::at('2027-01-11 09:00'));

        $component->call('cancel')->assertHasErrors('cancel')->assertSee(__('booking.errors.notice_period_passed'));

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed);
    });

    it('lets the customer withdraw a request not yet confirmed until it starts, even inside the notice period', function () {
        $appointment = myAppointment($this, '10:00', AppointmentStatus::Pending);
        CarbonImmutable::setTestNow(BookingWorld::at('2027-01-11 09:30'));

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->assertSee(__('appointments.actions.cancel_request'))
            ->assertSee(__('appointments.show.pending_cancel_until_start'))
            ->assertDontSee(__('appointments.actions.reschedule'))
            ->call('cancel')
            ->assertHasNoErrors();

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::CancelledByCustomer);
    });

    it('does not let a request be withdrawn once it has started', function () {
        $appointment = myAppointment($this, '10:00', AppointmentStatus::Pending);
        CarbonImmutable::setTestNow(BookingWorld::at('2027-01-11 10:01'));

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->assertDontSee(__('appointments.actions.cancel_request'))
            ->call('cancel')
            ->assertHasErrors('cancel');

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Pending);
    });

    it('limits the reason to 255 characters', function () {
        $appointment = myAppointment($this, '10:00');

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->set('cancelReason', str_repeat('x', 256))
            ->call('cancel')
            ->assertHasErrors(['cancelReason' => 'max']);

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed);
    });

    it('forbids changing cancelled, completed and no-show appointments', function (AppointmentStatus $status, string $action) {
        $appointment = myAppointment($this, '10:00', $status);

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->assertDontSee(__('appointments.actions.cancel'))
            ->call($action)
            ->assertForbidden();

        expect($appointment->fresh()->status)->toBe($status);
    })->with([
        AppointmentStatus::CancelledByShop,
        AppointmentStatus::CancelledByCustomer,
        AppointmentStatus::Completed,
        AppointmentStatus::NoShow,
    ])->with(['cancel', 'startReschedule', 'confirmReschedule']);
});

describe('reschedule', function () {
    it('moves the appointment to another slot with the same member', function () {
        $appointment = myAppointment($this, '10:00');
        $target = SlotOption::keyFor(BookingWorld::at('2027-01-12 15:00'));

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->call('startReschedule')
            ->assertSet('rescheduling', true)
            ->assertSet('rescheduleMemberId', $this->world->anna->id)
            ->call('selectDay', '2027-01-12')
            ->call('pickNewSlot', $target)
            ->assertSet('newSlotKey', $target)
            ->assertSee('Sposta a martedì 12/01 alle 15:00')
            ->call('confirmReschedule')
            ->assertHasNoErrors()
            ->assertSet('rescheduling', false)
            ->assertDispatched('toast');

        $appointment->refresh();
        expect($appointment->starts_at->equalTo(BookingWorld::at('2027-01-12 15:00')))->toBeTrue()
            ->and($appointment->shop_member_id)->toBe($this->world->anna->id)
            ->and($appointment->blocked_ends_at->equalTo(BookingWorld::at('2027-01-12 15:40')))->toBeTrue();
    });

    it('offers and accepts slots overlapping the appointment being moved (shift by 15 minutes)', function () {
        $appointment = myAppointment($this, '10:00');
        $target = SlotOption::keyFor(BookingWorld::at('10:15'));

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->call('startReschedule')
            ->call('selectDay', BookingWorld::DAY)
            ->assertSee('10:15')
            ->call('pickNewSlot', $target)
            ->assertSet('newSlotKey', $target)
            ->call('confirmReschedule')
            ->assertHasNoErrors();

        expect($appointment->fresh()->starts_at->equalTo(BookingWorld::at('10:15')))->toBeTrue();

        // The wizard (a new booking) still treats that time as taken.
        expect(app(Availability::class)->slotsForDay($this->shop, $this->world->service, $this->world->anna, BookingWorld::DAY))
            ->each(fn ($slot) => $slot->startsAt->equalTo(BookingWorld::at('10:15'))->toBeFalse());
    });

    it('with "anyone" keeps the member when free, otherwise takes a colleague', function () {
        $appointment = myAppointment($this, '10:00');
        Appointment::factory()->forService($this->world->service)->forMember($this->world->anna)->at(BookingWorld::at('14:00'))->create();

        $component = Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->call('startReschedule')
            ->call('chooseRescheduleMember', 'anyone')
            ->assertSet('rescheduleMemberId', null)
            ->call('selectDay', BookingWorld::DAY)
            ->call('pickNewSlot', SlotOption::keyFor(BookingWorld::at('14:00')))
            ->call('confirmReschedule')
            ->assertHasNoErrors();

        expect($appointment->fresh()->shop_member_id)->toBe($this->world->bruno->id);

        $component->call('startReschedule')
            ->call('chooseRescheduleMember', 'anyone')
            ->call('selectDay', BookingWorld::DAY)
            ->call('pickNewSlot', SlotOption::keyFor(BookingWorld::at('16:00')))
            ->call('confirmReschedule');

        expect($appointment->fresh()->shop_member_id)->toBe($this->world->bruno->id); // stays with Bruno
    });

    it('shows a friendly message when the new slot was taken meanwhile', function () {
        $appointment = myAppointment($this, '10:00');
        $target = SlotOption::keyFor(BookingWorld::at('11:00'));

        $component = Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->call('startReschedule')
            ->call('selectDay', BookingWorld::DAY)
            ->call('pickNewSlot', $target);

        Appointment::factory()->forService($this->world->service)->forMember($this->world->anna)->at(BookingWorld::at('11:00'))->create();

        $component->call('confirmReschedule')
            ->assertSet('newSlotKey', null)
            ->assertSet('rescheduling', true)
            ->assertSee(__('booking_flow.errors.slot_taken'));

        expect($appointment->fresh()->starts_at->equalTo(BookingWorld::at('10:00')))->toBeTrue();
    });

    it('refuses forged slots and members', function () {
        $appointment = myAppointment($this, '10:00');
        $otherShopMember = ShopMember::factory()->for(Shop::factory()->published()->create())->staff()->create();
        $unassigned = ShopMember::factory()->for($this->shop)->staff()->create();

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->call('startReschedule')
            ->call('chooseRescheduleMember', $otherShopMember->id)
            ->assertSet('rescheduleMemberId', $this->world->anna->id)
            ->assertSee(__('booking_flow.errors.member_unavailable'))
            ->call('chooseRescheduleMember', $unassigned->id)
            ->assertSet('rescheduleMemberId', $this->world->anna->id)
            ->call('pickNewSlot', SlotOption::keyFor(BookingWorld::at('08:00')))
            ->assertSet('newSlotKey', null)
            ->call('pickNewSlot', 'drop table')
            ->assertSet('newSlotKey', null)
            ->call('confirmReschedule')
            ->assertSee(__('booking_flow.errors.slot_taken'));

        expect($appointment->fresh()->starts_at->equalTo(BookingWorld::at('10:00')))->toBeTrue();
    });

    it('locks the component state', function (string $property, mixed $value) {
        $appointment = myAppointment($this, '10:00');

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->set($property, $value);
    })->with([
        ['appointment', 1],
        ['rescheduleMemberId', 1],
        ['newSlotKey', '2027-01-11T10:00:00Z'],
        ['rescheduling', true],
    ])->throws(CannotUpdateLockedPropertyException::class);

    it('only offers cancelling when the service can no longer be booked online', function () {
        $appointment = myAppointment($this, '10:00');
        $this->world->service->forceFill(['is_active' => false])->save();

        Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->assertDontSee(__('appointments.actions.reschedule'))
            ->assertSee(__('appointments.actions.cancel'))
            ->call('startReschedule')
            ->assertSet('rescheduling', false)
            ->assertSee(__('booking.errors.service_unavailable'));
    });

    it('refuses rescheduling after the notice period even with a picked slot', function () {
        $appointment = myAppointment($this, '2027-01-12 10:00');
        $component = Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
            ->call('startReschedule')
            ->call('selectDay', '2027-01-13')
            ->call('pickNewSlot', SlotOption::keyFor(BookingWorld::at('2027-01-13 10:00')));

        CarbonImmutable::setTestNow(BookingWorld::at('2027-01-11 10:30'));
        $component->call('confirmReschedule')->assertSee(__('booking.errors.notice_period_passed'));

        expect($appointment->fresh()->starts_at->equalTo(BookingWorld::at('2027-01-12 10:00')))->toBeTrue();
    });
});

describe('.ics', function () {
    it('downloads a calendar file with UTC times (winter and summer)', function (string $local, string $utcStart, string $utcEnd, string $file) {
        CarbonImmutable::setTestNow('2027-01-04 08:00:00');
        $appointment = myAppointment($this, $local);

        $response = $this->actingAs($this->user)->get(route('account.appointments.ics', $appointment))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$file.'"');

        $body = $response->getContent();
        expect($body)->toContain("UID:{$appointment->ulid}@avanti\r\n")
            ->toContain("DTSTART:{$utcStart}\r\n")
            ->toContain("DTEND:{$utcEnd}\r\n")
            ->toContain('SUMMARY:Taglio — '.IcsCalendar::escape($this->shop->name))
            ->toContain('LOCATION:'.IcsCalendar::escape($this->shop->name).'\\, Via Roma 1\\, 00100 Roma (RM)')
            ->toContain("STATUS:CONFIRMED\r\n")
            ->toContain('DTSTAMP:20270104T080000Z');
    })->with([
        'winter (CET)' => ['10:00', '20270111T090000Z', '20270111T093000Z', 'appuntamento-2027-01-11.ics'],
        'summer (CEST)' => ['2027-07-12 10:00', '20270712T080000Z', '20270712T083000Z', 'appuntamento-2027-07-12.ics'],
    ]);

    it('marks pending as tentative and cancelled as cancelled', function (AppointmentStatus $status, string $expected) {
        $appointment = myAppointment($this, '10:00', $status);

        expect($this->actingAs($this->user)->get(route('account.appointments.ics', $appointment))->getContent())
            ->toContain("STATUS:{$expected}\r\n");
    })->with([
        [AppointmentStatus::Pending, 'TENTATIVE'],
        [AppointmentStatus::CancelledByShop, 'CANCELLED'],
    ]);
});

it('keeps the service list of a different shop out of reach (tenant isolation)', function () {
    // A user's appointment in shop A cannot be moved to shop B's member, even when that id is eligible there.
    $appointment = myAppointment($this, '10:00');
    $other = Shop::factory()->published()->create();
    $otherService = Service::factory()->for($other)->create();
    $otherMember = ShopMember::factory()->for($other)->staff()->create();
    $otherService->staff()->attach($otherMember->id, ['shop_id' => $other->id]);

    Livewire::actingAs($this->user)->test(AppointmentShow::class, ['appointment' => $appointment])
        ->call('startReschedule')
        ->call('chooseRescheduleMember', $otherMember->id)
        ->assertSet('rescheduleMemberId', $this->world->anna->id);
});
