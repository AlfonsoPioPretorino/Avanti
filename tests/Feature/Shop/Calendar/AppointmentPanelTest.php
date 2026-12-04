<?php

declare(strict_types=1);

use App\Actions\Booking\UpdateInternalNote;
use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Calendar\AppointmentPanel;
use App\Models\Appointment;
use App\Models\AppointmentStatusChange;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-10 09:00:00');

    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare']);
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco']);
    $this->staff = $this->staffMember->user;
    $this->viewer = ShopMember::factory()->for($this->shop)->staff()->withPermissions([StaffPermission::ViewAllCalendars])->create()->user;

    $this->customer = Customer::factory()->for($this->shop)->create(['first_name' => 'Anna', 'last_name' => 'Verdi', 'phone' => '+393331234567']);
    $this->appointment = Appointment::factory()->forMember($this->ownerMember)->forCustomer($this->customer)->pending()
        ->at('2027-01-12 09:30:00', 45)
        ->create(['service_name' => 'Colore', 'price_cents' => 123456, 'customer_note' => 'Arrivo in bici', 'internal_note' => 'Cliente storica']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('opens the panel with every detail in local time', function () {
    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->assertDispatched('open-modal', name: 'appointment-panel')
        ->assertSet('internalNote', 'Cliente storica')
        ->assertSet('rescheduleDate', '2027-01-12')
        ->assertSet('rescheduleTime', '10:30')
        ->assertSet('rescheduleMember', (string) $this->ownerMember->id)
        ->assertSee(['Anna Verdi', 'Colore', 'Titolare', '12/01/2027, 10:30–11:15', '45 min', '€ 1.234,56', 'Arrivo in bici'])
        ->assertSee(AppointmentStatus::Pending->label())
        ->assertSee(__('enums.appointment_source.online'))
        ->assertSeeHtml("changeStatus('confirmed')")
        ->assertDontSeeHtml("changeStatus('completed')")
        ->assertSee(__('calendar.panel.cancel_submit'));
});

it('offers complete / no-show only once a confirmed appointment has started', function () {
    $confirmed = Appointment::factory()->forMember($this->ownerMember)->at('2027-01-10 08:00:00')->create();

    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $confirmed->ulid)
        ->assertSeeHtml(["changeStatus('completed')", "changeStatus('no_show')"])
        ->assertDontSeeHtml("changeStatus('confirmed')");

    $future = Appointment::factory()->forMember($this->ownerMember)->at('2027-01-20 08:00:00')->create();

    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $future->ulid)
        ->assertDontSeeHtml(["changeStatus('completed')", "changeStatus('no_show')"]);
});

it('shows no actions on finished appointments', function () {
    $done = Appointment::factory()->forMember($this->ownerMember)->status(AppointmentStatus::CancelledByShop)->at('2027-01-09 08:00:00')
        ->create(['cancellation_reason' => 'Malattia']);

    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $done->ulid)
        ->assertSee('Malattia')
        ->assertDontSee([__('calendar.panel.cancel_submit'), __('calendar.panel.reschedule_submit')]);
});

it('links the customer card when the customers area exists', function () {
    $html = Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->html();

    if (Route::has('shop.customers.show')) {
        expect($html)->toContain(route('shop.customers.show', ['shop' => $this->shop, 'customer' => $this->customer]));
    } else {
        expect($html)->not->toContain('/clienti/');
    }
});

it('renders the status history with reschedules in local time and who did it', function () {
    $by = $this->owner;
    $by->forceFill(['first_name' => 'Laura', 'last_name' => 'Neri'])->save();
    $rows = [
        ['from_status' => null, 'to_status' => 'pending', 'changed_by_user_id' => null, 'reason' => null, 'old_starts_at' => null, 'new_starts_at' => null],
        ['from_status' => 'pending', 'to_status' => 'pending', 'changed_by_user_id' => $by->id, 'reason' => null, 'old_starts_at' => '2027-01-11 09:30:00', 'new_starts_at' => '2027-01-12 09:30:00'],
        ['from_status' => 'pending', 'to_status' => 'confirmed', 'changed_by_user_id' => $by->id, 'reason' => 'Telefonata', 'old_starts_at' => null, 'new_starts_at' => null],
    ];
    foreach ($rows as $row) {
        (new AppointmentStatusChange)->forceFill([...$row, 'shop_id' => $this->shop->id, 'appointment_id' => $this->appointment->id, 'created_at' => '2027-01-09 17:00:00'])->save();
    }

    $html = Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->html();

    $position = 0;
    foreach ([
        __('calendar.panel.history_created', ['status' => AppointmentStatus::Pending->label()]),
        '09/01/2027 18:00',
        __('calendar.panel.history_rescheduled', ['from' => '11/01/2027 10:30', 'to' => '12/01/2027 10:30']),
        __('calendar.panel.history_by', ['name' => $by->full_name]),
        AppointmentStatus::Pending->label().' → '.AppointmentStatus::Confirmed->label(),
        'Telefonata',
    ] as $text) {
        $found = strpos($html, e($text), $position);
        expect($found)->not->toBeFalse("Missing (in order): {$text}");
        $position = $found + 1;
    }
});

it('saves the internal note through the action (trimmed, empty = null, max 2000)', function () {
    $component = Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->set('internalNote', '  Preferisce acqua frizzante  ')
        ->call('saveNote')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success', message: __('calendar.panel.note_saved'));

    expect($this->appointment->fresh()->internal_note)->toBe('Preferisce acqua frizzante');

    $component->set('internalNote', str_repeat('a', 2001))->call('saveNote')->assertHasErrors(['internalNote' => 'max']);
    expect($this->appointment->fresh()->internal_note)->toBe('Preferisce acqua frizzante');

    $component->set('internalNote', '   ')->call('saveNote')->assertHasNoErrors();
    expect($this->appointment->fresh()->internal_note)->toBeNull();
});

it('UpdateInternalNote rejects notes over the limit', function () {
    app(UpdateInternalNote::class)->handle($this->appointment, str_repeat('è', UpdateInternalNote::MAX_LENGTH + 1));
})->throws(InvalidArgumentException::class);

it('lets staff see colleagues with view_all_calendars, but not change them', function () {
    Livewire::actingAs($this->viewer)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->assertOk()
        ->assertSee('Cliente storica')
        ->assertDontSee([__('calendar.panel.save_note'), __('calendar.panel.cancel_submit')])
        ->set('internalNote', 'Hacked')
        ->call('saveNote')
        ->assertForbidden();

    expect($this->appointment->fresh()->internal_note)->toBe('Cliente storica');
});

it('forbids staff from opening colleagues appointments without view_all_calendars', function () {
    Livewire::actingAs($this->staff)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->assertForbidden();
});

it('lets staff manage their own appointments', function () {
    $own = Appointment::factory()->forMember($this->staffMember)->at('2027-01-12 14:00:00')->create();

    Livewire::actingAs($this->staff)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $own->ulid)
        ->assertSee(__('calendar.panel.save_note'))
        ->set('internalNote', 'Ok')
        ->call('saveNote')
        ->assertHasNoErrors();

    expect($own->fresh()->internal_note)->toBe('Ok');
});

it('shows the health warning near the internal note for health categories', function () {
    $this->shop->forceFill(['category_id' => Category::factory()->health()->create()->id])->save();

    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->assertSee(__('calendar.health_warning'));
});

it('returns 404 for another shop appointment in every action', function (string $method, array $args) {
    $otherShop = Shop::factory()->active()->create();
    $foreign = Appointment::factory()->forMember(ShopMember::factory()->for($otherShop)->owner()->create())->at('2027-01-12 09:30:00')
        ->create(['internal_note' => 'Segreto']);

    $component = Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop]);

    if ($method === 'open') {
        $component->call('open', $foreign->ulid)->assertNotFound();
    } else {
        // A tampered client state pointing at the foreign ulid.
        $component->set('ulid', $foreign->ulid)->assertNotFound();
        $component = Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
            ->call('open', $this->appointment->ulid);
        $component->set('ulid', $foreign->ulid);
        $component->call($method, ...$args)->assertNotFound();
    }

    expect($foreign->fresh())->internal_note->toBe('Segreto')->status->toBe(AppointmentStatus::Confirmed);
})->with([
    'open' => ['open', []],
    'note' => ['saveNote', []],
    'status' => ['changeStatus', ['completed']],
    'cancel' => ['cancel', []],
    'reschedule' => ['reschedule', []],
    'edit' => ['startEdit', []],
    'cancel step' => ['startCancel', []],
]);

it('rejects a reschedule target member from another shop', function () {
    $foreignMember = ShopMember::factory()->for(Shop::factory()->active()->create())->create();

    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->set('rescheduleMember', (string) $foreignMember->id)
        ->call('reschedule')
        ->assertNotFound();
});

it('rejects reassigning to a colleague without manage_all_appointments', function () {
    $own = Appointment::factory()->forMember($this->staffMember)->at('2027-01-12 14:00:00')->create();

    Livewire::actingAs($this->staff)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $own->ulid)
        ->assertDontSee('Titolare')
        ->set('rescheduleMember', (string) $this->ownerMember->id)
        ->call('reschedule')
        ->assertForbidden();
});

it('rejects unknown status actions', function () {
    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->call('changeStatus', 'cancelled_by_shop')
        ->assertStatus(422);
});

it('shows one action bar with edit and cancel instead of inline forms', function () {
    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->assertSet('mode', AppointmentPanel::MODE_VIEW)
        ->assertSeeHtml(['wire:click="startEdit"', 'wire:click="startCancel"'])
        ->assertDontSee([__('calendar.panel.reschedule_submit'), __('calendar.panel.cancel_keep')])
        ->assertDontSeeHtml('wire:confirm');
});

it('forbids the edit and cancel steps to members who cannot update the appointment', function (string $method) {
    Livewire::actingAs($this->viewer)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $this->appointment->ulid)
        ->assertDontSeeHtml(['wire:click="startEdit"', 'wire:click="startCancel"'])
        ->call($method)
        ->assertForbidden();
})->with(['startEdit', 'startCancel']);

it('refuses the edit and cancel steps on finished appointments', function (string $method) {
    $done = Appointment::factory()->forMember($this->ownerMember)->status(AppointmentStatus::Completed)->at('2027-01-09 08:00:00')->create();

    Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $done->ulid)
        ->assertDontSeeHtml(['wire:click="startEdit"', 'wire:click="startCancel"'])
        ->call($method)
        ->assertStatus(422);
})->with(['startEdit', 'startCancel']);

it('lists only members the user may reassign to in the edit form', function () {
    $own = Appointment::factory()->forMember($this->staffMember)->at('2027-01-12 14:00:00')->create();

    Livewire::actingAs($this->staff)->test(AppointmentPanel::class, ['shop' => $this->shop])
        ->call('open', $own->ulid)
        ->call('startEdit')
        ->assertSee('Marco')
        ->assertDontSee('Titolare');
});
