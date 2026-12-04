<?php

declare(strict_types=1);

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Calendar\AppointmentPanel;
use App\Livewire\Shop\Calendar\CalendarPage;
use App\Livewire\Shop\Calendar\ManualBooking;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\OpeningHour;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| Calendar flows that need the real booking engine (App\Domain\Booking\Availability and the
| App\Actions\Booking\* actions). Authorisation / tenant checks that run BEFORE the engine are
| covered in CalendarPageTest, AppointmentPanelTest and ManualBookingTest.
*/

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-22 08:00:00'); // Monday 09:00 in Rome (CET)

    $this->shop = Shop::factory()->active()->create();
    foreach (range(1, 7) as $day) {
        OpeningHour::factory()->for($this->shop)->on($day, '09:00', '19:00')->create();
    }

    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare']);
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco']);
    $this->staff = $this->staffMember->user;

    $this->service = Service::factory()->for($this->shop)->create([
        'name' => 'Taglio', 'duration_minutes' => 30, 'buffer_before_minutes' => 0, 'buffer_after_minutes' => 0,
        'price_cents' => 2500, 'is_active' => true,
    ]);
    foreach ([$this->ownerMember, $this->staffMember] as $member) {
        $this->service->staff()->attach($member->id, ['shop_id' => $this->shop->id]);
    }

    $this->customer = Customer::factory()->for($this->shop)->create(['first_name' => 'Anna', 'last_name' => 'Verdi']);

    // Tuesday 23/03/2027 10:00 Rome (CET) = 09:00 UTC.
    $this->appointment = Appointment::factory()->forMember($this->ownerMember)->forService($this->service)->forCustomer($this->customer)
        ->pending()->at('2027-03-23 09:00:00')->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function calendarOpenPanel(object $test, ?Appointment $appointment = null): Testable
{
    return Livewire::actingAs($test->owner)->test(AppointmentPanel::class, ['shop' => $test->shop])
        ->call('open', ($appointment ?? $test->appointment)->ulid);
}

it('confirms a pending appointment and records the history', function () {
    calendarOpenPanel($this)
        ->call('changeStatus', 'confirmed')
        ->assertDispatched('toast', type: 'success')
        ->assertDispatched('calendar-refresh');

    expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and($this->appointment->statusChanges()->latest('id')->first())
        ->to_status->toBe(AppointmentStatus::Confirmed)
        ->changed_by_user_id->toBe($this->owner->id);
});

it('completes and marks no-show once started', function () {
    $started = Appointment::factory()->forMember($this->ownerMember)->forService($this->service)->forCustomer($this->customer)
        ->at('2027-03-22 07:30:00')->create();
    $other = Appointment::factory()->forMember($this->ownerMember)->forService($this->service)->forCustomer($this->customer)
        ->at('2027-03-22 07:00:00')->create();

    calendarOpenPanel($this, $started)->call('changeStatus', 'completed')->assertDispatched('toast', type: 'success');
    calendarOpenPanel($this, $other)->call('changeStatus', 'no_show')->assertDispatched('toast', type: 'success');

    expect($started->fresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($other->fresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and($this->customer->fresh()->no_show_count)->toBe(1);
});

it('shows the engine error when a transition is not allowed yet', function () {
    $this->appointment->forceFill(['status' => AppointmentStatus::Confirmed])->save();

    calendarOpenPanel($this)
        ->call('changeStatus', 'completed')
        ->assertDispatched('toast', type: 'error', message: __('booking.errors.not_started_yet'));

    expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed);
});

it('cancels with a reason and frees the slot', function () {
    calendarOpenPanel($this)
        ->set('cancelReason', ' Malattia ')
        ->call('cancel')
        ->assertDispatched('toast', type: 'success', message: __('calendar.panel.cancelled'));

    expect($this->appointment->fresh())
        ->status->toBe(AppointmentStatus::CancelledByShop)
        ->cancellation_reason->toBe('Malattia');
});

it('reschedules from the panel in local time, DST-safe', function () {
    // Monday 29/03/2027 (after the spring change): 11:00 Rome = 09:00 UTC.
    calendarOpenPanel($this)
        ->set('rescheduleDate', '2027-03-29')
        ->set('rescheduleTime', '11:00')
        ->call('reschedule')
        ->assertHasNoErrors()
        ->assertSet('conflicts', [])
        ->assertDispatched('toast', type: 'success', message: __('calendar.panel.rescheduled'));

    $fresh = $this->appointment->fresh();
    expect($fresh->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-29 09:00')
        ->and($fresh->statusChanges()->latest('id')->first())
        ->old_starts_at->format('Y-m-d H:i')->toBe('2027-03-23 09:00');
});

it('asks for confirmation outside the hours, then overrides', function () {
    $component = calendarOpenPanel($this)
        ->set('rescheduleDate', '2027-03-24')
        ->set('rescheduleTime', '20:00')
        ->call('reschedule')
        ->assertSet('conflicts', [__('booking.conflicts.outside_working_hours')])
        ->assertSee(__('calendar.conflicts.override'));

    expect($this->appointment->fresh()->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-23 09:00');

    $component->set('confirmOverride', true)->call('reschedule')->assertSet('conflicts', []);

    expect($this->appointment->fresh()->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-24 19:00');
});

it('needs an explicit double-booking confirmation for overlaps (owner only)', function () {
    Appointment::factory()->forMember($this->ownerMember)->forService($this->service)->at('2027-03-24 09:00:00')->create();

    $component = calendarOpenPanel($this)
        ->set('rescheduleDate', '2027-03-24')
        ->set('rescheduleTime', '10:00')
        ->call('reschedule')
        ->assertSet('conflictOverlap', true)
        ->assertSee(__('calendar.conflicts.double_book'))
        ->set('confirmOverride', true)
        ->call('reschedule')
        ->assertSet('conflictOverlap', true);

    expect($this->appointment->fresh()->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-23 09:00');

    $component->set('confirmDoubleBook', true)->call('reschedule')->assertSet('conflicts', []);
    expect($this->appointment->fresh()->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-24 09:00');
});

it('never lets staff without manage_all_appointments double book', function () {
    $own = Appointment::factory()->forMember($this->staffMember)->forService($this->service)->at('2027-03-23 13:00:00')->create();
    Appointment::factory()->forMember($this->staffMember)->forService($this->service)->at('2027-03-24 09:00:00')->create();

    Livewire::actingAs($this->staff)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $own->ulid)
        ->set('rescheduleDate', '2027-03-24')
        ->set('rescheduleTime', '10:00')
        ->set('confirmOverride', true)
        ->set('confirmDoubleBook', true)
        ->call('reschedule')
        ->assertSee(__('calendar.conflicts.overlap_forbidden'));

    expect($own->fresh()->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-23 13:00');
});

it('reassigns to another member when allowed', function () {
    calendarOpenPanel($this)
        ->set('rescheduleMember', (string) $this->staffMember->id)
        ->call('reschedule')
        ->assertDispatched('toast', type: 'success');

    expect($this->appointment->fresh()->shop_member_id)->toBe($this->staffMember->id);
});

it('moves an appointment by drag & drop (wall clock → UTC, DST-safe)', function () {
    // Drop on Monday 29/03/2027 10:00 Rome (CEST) = 08:00 UTC; duration kept.
    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('move', $this->appointment->ulid, '2027-03-29T10:00', null, false, false)
        ->assertReturned(fn (array $result): bool => $result['status'] === 'ok' && $result['message'] === __('calendar.moved'));

    expect($this->appointment->fresh())
        ->starts_at->utc()->format('Y-m-d H:i')->toBe('2027-03-29 08:00')
        ->duration_minutes->toBe(30);
});

it('resizes an appointment', function () {
    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('move', $this->appointment->ulid, '2027-03-23T10:00', '2027-03-23T10:45', false, false)
        ->assertReturned(fn (array $result): bool => $result['status'] === 'ok');

    expect($this->appointment->fresh())
        ->duration_minutes->toBe(45)
        ->ends_at->utc()->format('Y-m-d H:i')->toBe('2027-03-23 09:45');
});

it('returns conflicts on drop and moves only after confirmation', function () {
    $component = Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('move', $this->appointment->ulid, '2027-03-23T20:00', null, false, false)
        ->assertReturned(fn (array $result): bool => $result['status'] === 'conflicts'
            && $result['conflicts'] === [__('booking.conflicts.outside_working_hours')]
            && $result['overlap'] === false && $result['canDoubleBook'] === true);

    expect($this->appointment->fresh()->starts_at->utc()->format('H:i'))->toBe('09:00');

    $component->call('move', $this->appointment->ulid, '2027-03-23T20:00', null, true, false)
        ->assertReturned(fn (array $result): bool => $result['status'] === 'ok');

    expect($this->appointment->fresh()->starts_at->utc()->format('H:i'))->toBe('19:00');
});

it('creates a manual booking for an existing customer', function () {
    Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', '2027-03-29T11:00', (string) $this->staffMember->id)
        ->set('serviceId', (string) $this->service->id)
        ->set('customerUlid', $this->customer->ulid)
        ->set('customerNote', 'Prima volta')
        ->set('internalNote', 'Chiamare il giorno prima')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('close-modal', name: 'manual-booking')
        ->assertDispatched('calendar-refresh');

    $created = Appointment::query()->where('shop_member_id', $this->staffMember->id)->sole();
    expect($created)
        ->source->toBe(AppointmentSource::Manual)
        ->customer_id->toBe($this->customer->id)
        ->created_by_user_id->toBe($this->owner->id)
        ->customer_note->toBe('Prima volta')
        ->internal_note->toBe('Chiamare il giorno prima')
        ->and($created->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-29 09:00');
});

it('warns about conflicts on manual booking and books after the explicit confirmation', function () {
    $component = Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', '2027-03-29T20:00', (string) $this->ownerMember->id)
        ->set('serviceId', (string) $this->service->id)
        ->set('customerUlid', $this->customer->ulid)
        ->call('save')
        ->assertSet('conflicts', [__('booking.conflicts.outside_working_hours')])
        ->assertSee(__('calendar.manual.submit_anyway'));

    expect(Appointment::query()->where('shop_member_id', $this->ownerMember->id)->count())->toBe(1);

    $component->set('confirmOverride', true)->call('save')->assertDispatched('calendar-refresh');
    expect(Appointment::query()->where('shop_member_id', $this->ownerMember->id)->count())->toBe(2);
});

it('creates a guest customer together with the manual booking', function () {
    Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', '2027-03-29T12:00', (string) $this->ownerMember->id)
        ->set('serviceId', (string) $this->service->id)
        ->set('customerMode', 'new')
        ->set('firstName', 'Luca')
        ->set('lastName', 'Bianchi')
        ->set('phone', '333 123 4567')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('calendar-refresh');

    $guest = Customer::query()->where('shop_id', $this->shop->id)->where('first_name', 'Luca')->sole();
    expect($guest->isGuest())->toBeTrue()
        ->and(Appointment::query()->where('customer_id', $guest->id)->exists())->toBeTrue();
});

it('does not create the guest when the booking stops on conflicts', function () {
    Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', '2027-03-29T20:00', (string) $this->ownerMember->id)
        ->set('serviceId', (string) $this->service->id)
        ->set('customerMode', 'new')
        ->set('firstName', 'Luca')
        ->set('email', 'luca@example.test')
        ->call('save')
        ->assertSet('conflicts', [__('booking.conflicts.outside_working_hours')]);

    expect(Customer::query()->where('first_name', 'Luca')->exists())->toBeFalse();
});

it('never lets a booking span midnight, even when confirmed', function () {
    $component = Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', '2027-03-29T23:45', (string) $this->ownerMember->id)
        ->set('serviceId', (string) $this->service->id)
        ->set('customerUlid', $this->customer->ulid)
        ->call('save')
        ->assertSet('conflictOverridable', false)
        ->assertSee(__('calendar.conflicts.not_overridable'))
        ->set('confirmOverride', true)
        ->set('confirmDoubleBook', true)
        ->call('save')
        ->assertSet('conflictOverridable', false);

    expect(Appointment::query()->where('shop_member_id', $this->ownerMember->id)->count())->toBe(1);

    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('move', $this->appointment->ulid, '2027-03-23T23:45', null, true, true)
        ->assertReturned(fn (array $result): bool => $result['status'] === 'conflicts' && $result['overridable'] === false);
});

it('lets staff with manage_all_appointments book for colleagues', function () {
    $manager = ShopMember::factory()->for($this->shop)->staff()->withPermissions([StaffPermission::ManageAllAppointments])->create()->user;

    Livewire::actingAs($manager)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', '2027-03-29T15:00', (string) $this->staffMember->id)
        ->set('serviceId', (string) $this->service->id)
        ->set('customerUlid', $this->customer->ulid)
        ->call('save')
        ->assertHasNoErrors();

    expect(Appointment::query()->where('shop_member_id', $this->staffMember->id)->count())->toBe(1);
});

it('reassigns to another member from the edit form, keeping the time, and records it in the history', function () {
    calendarOpenPanel($this)
        ->call('startEdit')
        ->assertSet('mode', AppointmentPanel::MODE_EDIT)
        ->assertSee(['Titolare', 'Marco', __('calendar.panel.reschedule_unchanged')])
        ->set('rescheduleMember', (string) $this->staffMember->id)
        ->assertSee(__('calendar.panel.reschedule_notify'))
        ->call('reschedule')
        ->assertHasNoErrors()
        ->assertSet('mode', AppointmentPanel::MODE_VIEW)
        ->assertDispatched('toast', type: 'success', message: __('calendar.panel.reassigned', ['name' => 'Marco']))
        ->assertSee(__('calendar.panel.history_reassigned', ['from' => 'Titolare', 'to' => 'Marco']))
        ->assertDontSee(__('calendar.panel.history_rescheduled', ['from' => '23/03/2027 10:00', 'to' => '23/03/2027 10:00']));

    $fresh = $this->appointment->fresh();
    $change = $fresh->statusChanges()->latest('id')->first();

    expect($fresh->shop_member_id)->toBe($this->staffMember->id)
        ->and($fresh->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-23 09:00')
        ->and($change->old_shop_member_id)->toBe($this->ownerMember->id)
        ->and($change->new_shop_member_id)->toBe($this->staffMember->id)
        ->and($change->isMove())->toBeFalse()
        ->and($change->isReassignment())->toBeTrue();
});

it('moves and reassigns in one save', function () {
    calendarOpenPanel($this)
        ->call('startEdit')
        ->set('rescheduleDate', '2027-03-24')
        ->set('rescheduleTime', '11:00')
        ->set('rescheduleMember', (string) $this->staffMember->id)
        ->call('reschedule')
        ->assertDispatched('toast', type: 'success', message: __('calendar.panel.moved_and_reassigned', ['name' => 'Marco']));

    $fresh = $this->appointment->fresh();
    expect($fresh->shop_member_id)->toBe($this->staffMember->id)
        ->and($fresh->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-24 10:00');
});

it('does not write anything when the edit form has no change', function () {
    $before = $this->appointment->statusChanges()->count();

    calendarOpenPanel($this)
        ->call('startEdit')
        ->call('reschedule')
        ->assertSet('mode', AppointmentPanel::MODE_VIEW)
        ->assertNotDispatched('toast');

    expect($this->appointment->statusChanges()->count())->toBe($before);
});

it('keeps the edit form open on conflicts', function () {
    calendarOpenPanel($this)
        ->set('rescheduleDate', '2027-03-24')
        ->set('rescheduleTime', '20:00')
        ->call('reschedule')
        ->assertSet('mode', AppointmentPanel::MODE_EDIT)
        ->assertSee(__('calendar.manual.submit_anyway'));
});

it('marks members who do not perform the service in the edit form', function () {
    $other = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Giulia']);

    calendarOpenPanel($this)
        ->call('startEdit')
        ->assertSee(['Giulia', __('calendar.panel.reschedule_not_performer')]);

    $this->service->staff()->attach($other->id, ['shop_id' => $this->shop->id]);

    calendarOpenPanel($this)
        ->call('startEdit')
        ->assertDontSee(__('calendar.panel.reschedule_not_performer'));
});

it('cancels through the confirmation step, and can go back without cancelling', function () {
    $component = calendarOpenPanel($this)
        ->call('startCancel')
        ->assertSet('mode', AppointmentPanel::MODE_CANCEL)
        ->assertSee([__('calendar.panel.cancel_keep'), __('calendar.panel.cancel_reason_hint')])
        ->set('cancelReason', 'Chiusura')
        ->call('back')
        ->assertSet('mode', AppointmentPanel::MODE_VIEW)
        ->assertSet('cancelReason', '');

    expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::Pending);

    $component->call('startCancel')->set('cancelReason', 'Chiusura')->call('cancel')
        ->assertSet('mode', AppointmentPanel::MODE_VIEW)
        ->assertDispatched('toast', type: 'success', message: __('calendar.panel.cancelled'));

    expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::CancelledByShop);
});
