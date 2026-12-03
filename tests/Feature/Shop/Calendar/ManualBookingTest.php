<?php

declare(strict_types=1);

use App\Enums\StaffPermission;
use App\Livewire\Shop\Calendar\ManualBooking;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-10 09:07:00'); // 10:07 in Rome

    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare', 'sort_order' => 0]);
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco', 'sort_order' => 1]);
    $this->staff = $this->staffMember->user;
    $this->service = Service::factory()->for($this->shop)->create(['name' => 'Taglio', 'duration_minutes' => 30, 'is_active' => true]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('opens prefilled from the clicked slot (local wall clock) and column', function () {
    Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', '2027-03-28T09:15', (string) $this->staffMember->id)
        ->assertDispatched('open-modal', name: 'manual-booking')
        ->assertSet('date', '2027-03-28')
        ->assertSet('time', '09:15')
        ->assertSet('memberId', (string) $this->staffMember->id)
        ->assertSee(['Taglio', 'Titolare', 'Marco']);
});

it('defaults to the next quarter hour and to the current member', function () {
    Livewire::actingAs($this->staff)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open')
        ->assertSet('date', '2027-01-10')
        ->assertSet('time', '10:15')
        ->assertSet('memberId', (string) $this->staffMember->id);
});

it('moves a non-existent DST slot forward like the rest of the app', function () {
    Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', '2027-03-28T02:30')
        ->assertSet('time', '03:30');
});

it('only offers the members the user may book for', function () {
    Livewire::actingAs($this->staff)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', null, (string) $this->ownerMember->id)
        ->assertSet('memberId', (string) $this->staffMember->id)
        ->assertDontSee('Titolare');

    $manager = ShopMember::factory()->for($this->shop)->staff()->withPermissions([StaffPermission::ManageAllAppointments])->create()->user;
    Livewire::actingAs($manager)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open', null, (string) $this->ownerMember->id)
        ->assertSet('memberId', (string) $this->ownerMember->id);
});

it('searches only this shop customers by name, phone or email', function () {
    $anna = Customer::factory()->for($this->shop)->create(['first_name' => 'Anna', 'last_name' => 'Verdi', 'phone' => '+393331112222', 'email' => 'anna@example.test']);
    Customer::factory()->for($this->shop)->create(['first_name' => 'Bruno', 'last_name' => 'Neri', 'email' => null]);
    Customer::factory()->for(Shop::factory()->create())->create(['first_name' => 'Annalisa', 'last_name' => 'Altrove']);

    $component = Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])->call('open');

    $component->set('customerSearch', 'ann')->assertSee('Anna Verdi')->assertDontSee(['Annalisa', 'Bruno']);
    $component->set('customerSearch', 'anna verdi')->assertSee('Anna Verdi');
    $component->set('customerSearch', '1112222')->assertSee('Anna Verdi');
    $component->set('customerSearch', '%_')->assertSee(__('calendar.manual.no_results'));

    $component->call('selectCustomer', $anna->ulid)
        ->assertSet('customerUlid', $anna->ulid)
        ->assertSet('customerSearch', 'Anna Verdi');
});

it('refuses to select a customer of another shop', function () {
    $foreign = Customer::factory()->for(Shop::factory()->create())->create();

    Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('selectCustomer', $foreign->ulid)
        ->assertNotFound();
});

it('validates the form before booking', function () {
    Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open')
        ->set('date', '28/03/2027')
        ->call('save')
        ->assertHasErrors(['serviceId' => 'required', 'date' => 'date_format', 'customerUlid' => 'required']);
});

it('rejects services, members and customers of another shop on save', function (string $field) {
    $otherShop = Shop::factory()->create();
    $customer = Customer::factory()->for($this->shop)->create();
    $values = [
        'serviceId' => (string) $this->service->id,
        'memberId' => (string) $this->ownerMember->id,
        'customerUlid' => $customer->ulid,
    ];
    $values[$field] = match ($field) {
        'serviceId' => (string) Service::factory()->for($otherShop)->create()->id,
        'memberId' => (string) ShopMember::factory()->for($otherShop)->create()->id,
        'customerUlid' => Customer::factory()->for($otherShop)->create()->ulid,
    };

    $component = Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])->call('open');
    foreach ($values as $key => $value) {
        $component->set($key, $value);
    }
    $component->set('date', '2027-01-12')->set('time', '10:00')->call('save')->assertNotFound();
})->with(['serviceId', 'memberId', 'customerUlid']);

it('forbids booking for a colleague without manage_all_appointments', function () {
    $customer = Customer::factory()->for($this->shop)->create();

    Livewire::actingAs($this->staff)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open')
        ->set('serviceId', (string) $this->service->id)
        ->set('memberId', (string) $this->ownerMember->id)
        ->set('customerUlid', $customer->ulid)
        ->call('save')
        ->assertForbidden();
});

it('shows the empty state without active services', function () {
    $this->service->forceFill(['is_active' => false])->save();

    Livewire::actingAs($this->owner)->test(ManualBooking::class, ['shop' => $this->shop])
        ->call('open')
        ->assertSee(__('calendar.manual.no_services'));
});
