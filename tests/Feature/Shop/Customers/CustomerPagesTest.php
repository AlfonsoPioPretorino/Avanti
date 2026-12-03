<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Customers\CustomerIndex;
use App\Livewire\Shop\Customers\ShowCustomer;
use App\Models\Appointment;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 09:00', 'UTC'));

    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Gino']);
    $this->colleague = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Carla']);

    $this->otherShop = Shop::factory()->active()->create();
    ShopMember::factory()->for($this->otherShop)->owner()->create();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function customersUrl(Shop $shop, ?Customer $customer = null): string
{
    return $customer === null
        ? route('shop.customers.index', ['shop' => $shop])
        : route('shop.customers.show', ['shop' => $shop, 'customer' => $customer]);
}

describe('list', function () {
    it('lists only this shop customers, without soft-deleted ones, with visits and no-shows', function () {
        $mario = Customer::factory()->for($this->shop)->create(['first_name' => 'Mario', 'last_name' => 'Rossi', 'no_show_count' => 2]);
        Appointment::factory()->forCustomer($mario)->forMember($this->staffMember)
            ->at('2027-03-01 10:00')->status(AppointmentStatus::Completed)->create();
        Appointment::factory()->forCustomer($mario)->forMember($this->staffMember)
            ->at('2027-03-05 16:30')->status(AppointmentStatus::Completed)->create();
        Appointment::factory()->forCustomer($mario)->forMember($this->staffMember)
            ->at('2027-03-08 10:00')->status(AppointmentStatus::CancelledByShop)->create();

        Customer::factory()->for($this->shop)->create(['first_name' => 'Cancellato', 'deleted_at' => now()]);
        Customer::factory()->for($this->otherShop)->create(['first_name' => 'Estraneo']);

        $this->actingAs($this->staffMember->user)->get(customersUrl($this->shop))
            ->assertOk()
            ->assertSee('Mario Rossi')
            ->assertSee('05/03/2027')
            ->assertDontSee('Cancellato')
            ->assertDontSee('Estraneo')
            ->assertSee(customersUrl($this->shop, $mario), false);

        $row = Livewire::actingAs($this->owner)->test(CustomerIndex::class, ['shop' => $this->shop])
            ->instance()->customers->first();

        expect($row->visits_count)->toBe(2)
            ->and($row->no_show_count)->toBe(2);
    });

    it('searches by name, phone and e-mail', function (string $term, array $expected) {
        Customer::factory()->for($this->shop)->create(['first_name' => 'Mario', 'last_name' => 'Rossi', 'phone' => '+393331112222', 'email' => 'mario@example.com']);
        Customer::factory()->for($this->shop)->create(['first_name' => 'Anna', 'last_name' => 'Bianchi', 'phone' => '+393339998888', 'email' => 'anna@posta.it']);
        Customer::factory()->for($this->shop)->create(['first_name' => 'Luca', 'last_name' => 'Verdi_x', 'phone' => null, 'email' => 'luca%@example.com']);
        Customer::factory()->for($this->otherShop)->create(['first_name' => 'Mario', 'last_name' => 'Estraneo', 'phone' => '+393331112222']);

        $names = Livewire::actingAs($this->owner)->test(CustomerIndex::class, ['shop' => $this->shop])
            ->set('search', $term)
            ->instance()->customers->getCollection()->map->full_name->all();

        expect($names)->toBe($expected);
    })->with([
        'first name' => ['mar', ['Mario Rossi']],
        'full name' => ['Anna Bianchi', ['Anna Bianchi']],
        'phone with spaces' => ['333 999', ['Anna Bianchi']],
        'phone with prefix' => ['+39 333 111', ['Mario Rossi']],
        'e-mail' => ['posta.it', ['Anna Bianchi']],
        'wildcards are literal' => ['%', ['Luca Verdi_x']],
        'underscore is literal' => ['i_x', ['Luca Verdi_x']],
        'no match' => ['zzz', []],
    ]);

    it('paginates and resets the page on search', function () {
        Customer::factory()->for($this->shop)->count(CustomerIndex::PER_PAGE + 3)->create();

        Livewire::actingAs($this->owner)->test(CustomerIndex::class, ['shop' => $this->shop])
            ->assertSee(__('customers.index.page', ['current' => 1, 'last' => 2]))
            ->call('nextPage')
            ->assertSee(__('customers.index.page', ['current' => 2, 'last' => 2]))
            ->set('search', 'a')
            ->assertSet('paginators.page', 1);
    });
});

describe('create', function () {
    it('lets any member create a guest and redirects to it', function () {
        Livewire::actingAs($this->staffMember->user)->test(CustomerIndex::class, ['shop' => $this->shop])
            ->set('first_name', 'Paolo')
            ->set('phone', '333 444 5555')
            ->call('create')
            ->assertHasNoErrors()
            ->assertRedirect();

        $customer = Customer::query()->where('first_name', 'Paolo')->sole();

        expect($customer->shop_id)->toBe($this->shop->id)
            ->and($customer->phone)->toBe('+393334445555')
            ->and($customer->user_id)->toBeNull();
    });

    it('shows validation errors', function () {
        Livewire::actingAs($this->owner)->test(CustomerIndex::class, ['shop' => $this->shop])
            ->set('first_name', '')
            ->call('create')
            ->assertHasErrors(['first_name', 'phone']);

        expect(Customer::query()->count())->toBe(0);
    });
});

describe('detail', function () {
    it('returns 404 for another shop customer and for soft-deleted customers', function () {
        $foreign = Customer::factory()->for($this->otherShop)->create();
        $deleted = Customer::factory()->for($this->shop)->create(['deleted_at' => now()]);

        $this->actingAs($this->owner)
            ->get(route('shop.customers.show', ['shop' => $this->shop, 'customer' => $foreign->ulid]))
            ->assertNotFound();
        $this->actingAs($this->owner)->get(customersUrl($this->shop, $deleted))->assertNotFound();
    });

    it('returns 404 to non-members', function () {
        $customer = Customer::factory()->for($this->shop)->create();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)->get(customersUrl($this->shop, $customer))->assertNotFound();
        $this->actingAs($outsider)->get(customersUrl($this->shop))->assertNotFound();
    });

    it('shows contact data, no-show count and history with snapshots in shop time', function () {
        $customer = Customer::factory()->for($this->shop)->create([
            'first_name' => 'Mario', 'last_name' => 'Rossi', 'phone' => '+393331234567', 'email' => 'mario@example.com', 'no_show_count' => 3,
        ]);
        // 21:30 UTC in summer = 23:30 in Rome.
        Appointment::factory()->forCustomer($customer)->forMember($this->staffMember)
            ->at('2026-07-15 21:30')->status(AppointmentStatus::Completed)
            ->state(['service_name' => 'Barba e capelli', 'price_cents' => 123456])->create();
        Appointment::factory()->forCustomer($customer)->forMember($this->staffMember)
            ->at('2027-03-20 09:00')->state(['service_name' => 'Taglio futuro', 'price_cents' => null])->create();

        $this->actingAs($this->owner)->get(customersUrl($this->shop, $customer))
            ->assertOk()
            ->assertSee('Mario Rossi')
            ->assertSee('+39 333 123 4567')
            ->assertSee('mario@example.com')
            ->assertSeeInOrder([__('customers.history.upcoming'), '20/03/2027 10:00', 'Taglio futuro', __('customers.history.past'), '15/07/2026 23:30', 'Barba e capelli'])
            ->assertSee('€ 1.234,56')
            ->assertSee(__('customers.history.price_on_request'))
            ->assertSee(__('enums.appointment_status.completed'))
            ->assertSee('Gino');
    });

    it('shows the account data read-only for customers linked to a user', function () {
        $user = User::factory()->create(['first_name' => 'Giulia', 'last_name' => 'Neri', 'phone' => '+393401112233']);
        $customer = Customer::factory()->for($this->shop)->forUser($user)->create();

        Livewire::actingAs($this->owner)->test(ShowCustomer::class, ['shop' => $this->shop, 'customer' => $customer])
            ->assertSee('Giulia Neri')
            ->assertSee('+39 340 111 2233')
            ->assertSee(__('customers.show.registered_hint'))
            ->assertDontSee(__('customers.show.edit_contact'))
            ->set('first_name', 'Hacked')
            ->set('phone', '3331234567')
            ->call('saveContact')
            ->assertForbidden();

        expect($customer->fresh()->first_name)->toBe('Giulia');
    });

    it('lets members edit a guest contact data', function () {
        $customer = Customer::factory()->for($this->shop)->create(['first_name' => 'Mario']);

        Livewire::actingAs($this->staffMember->user)->test(ShowCustomer::class, ['shop' => $this->shop, 'customer' => $customer])
            ->set('first_name', 'Marco')
            ->set('phone', '333 000 1111')
            ->call('saveContact')
            ->assertHasNoErrors();

        expect($customer->fresh())->first_name->toBe('Marco')->phone->toBe('+393330001111');
    });

    it('lets only members with manage_customers edit the notes', function () {
        $customer = Customer::factory()->for($this->shop)->create(['notes' => 'Originale']);
        $limited = ShopMember::factory()->for($this->shop)->withPermissions([])->create();

        Livewire::actingAs($this->staffMember->user)->test(ShowCustomer::class, ['shop' => $this->shop, 'customer' => $customer])
            ->assertSee(__('customers.notes.save'))
            ->set('notes', 'Preferisce il mattino')
            ->call('saveNotes')
            ->assertHasNoErrors();
        expect($customer->fresh()->notes)->toBe('Preferisce il mattino');

        Livewire::actingAs($limited->user)->test(ShowCustomer::class, ['shop' => $this->shop, 'customer' => $customer->fresh()])
            ->assertSee('Preferisce il mattino')
            ->assertSee(__('customers.notes.read_only'))
            ->assertDontSee(__('customers.notes.save'))
            ->set('notes', 'Hacked')
            ->call('saveNotes')
            ->assertForbidden();
        expect($customer->fresh()->notes)->toBe('Preferisce il mattino');
    });

    it('validates the notes length', function () {
        $customer = Customer::factory()->for($this->shop)->create();

        Livewire::actingAs($this->owner)->test(ShowCustomer::class, ['shop' => $this->shop, 'customer' => $customer])
            ->set('notes', str_repeat('a', 2001))
            ->call('saveNotes')
            ->assertHasErrors(['notes']);
    });

    it('shows the health warning only for health categories', function (bool $health) {
        $shop = Shop::factory()->active()->for(Category::factory()->state(['is_health' => $health]))->create();
        $owner = ShopMember::factory()->for($shop)->owner()->create()->user;
        $customer = Customer::factory()->for($shop)->create();

        $response = $this->actingAs($owner)->get(customersUrl($shop, $customer))->assertOk();

        $health
            ? $response->assertSee(__('customers.notes.health_warning'))
            : $response->assertDontSee(__('customers.notes.health_warning'));
        $response->assertSee(__('customers.notes.hint'));
    })->with(['health category' => true, 'other category' => false]);

    it('shows staff only the appointments they may see', function () {
        $customer = Customer::factory()->for($this->shop)->create();
        Appointment::factory()->forCustomer($customer)->forMember($this->staffMember)
            ->at('2027-03-01 10:00')->state(['service_name' => 'Servizio di Gino'])->create();
        Appointment::factory()->forCustomer($customer)->forMember($this->colleague)
            ->at('2027-03-02 10:00')->state(['service_name' => 'Servizio di Carla'])->create();

        $this->actingAs($this->staffMember->user)->get(customersUrl($this->shop, $customer))
            ->assertOk()
            ->assertSee('Servizio di Gino')
            ->assertDontSee('Servizio di Carla')
            ->assertSee(__('customers.history.limited'));

        $viewer = ShopMember::factory()->for($this->shop)->withPermissions([StaffPermission::ViewAllCalendars])->create();

        $this->actingAs($viewer->user)->get(customersUrl($this->shop, $customer))
            ->assertSee('Servizio di Gino')
            ->assertSee('Servizio di Carla')
            ->assertDontSee(__('customers.history.limited'));

        $this->actingAs($this->owner)->get(customersUrl($this->shop, $customer))
            ->assertSee('Servizio di Gino')
            ->assertSee('Servizio di Carla');
    });
});

describe('tenant isolation (Livewire)', function () {
    it('refuses to mount the detail of another shop customer through this shop', function () {
        $foreign = Customer::factory()->for($this->otherShop)->create();

        Livewire::actingAs($this->owner)->test(ShowCustomer::class, ['shop' => $this->shop, 'customer' => $foreign])
            ->assertNotFound();
    });

    it('does not let the client swap the locked customer', function () {
        $customer = Customer::factory()->for($this->shop)->create();
        $foreign = Customer::factory()->for($this->otherShop)->create(['notes' => 'Originale']);

        expect(fn () => Livewire::actingAs($this->owner)->test(ShowCustomer::class, ['shop' => $this->shop, 'customer' => $customer])
            ->set('customer', $foreign->id))->toThrow(Exception::class);

        expect($foreign->fresh()->notes)->toBe('Originale');
    });

    it('creates guests only in the component shop', function () {
        Livewire::actingAs($this->owner)->test(CustomerIndex::class, ['shop' => $this->shop])
            ->set('first_name', 'Paolo')
            ->set('email', 'paolo@example.com')
            ->call('create');

        expect(Customer::query()->where('first_name', 'Paolo')->sole()->shop_id)->toBe($this->shop->id);
    });

    it('denies other shops owners on the components', function () {
        $intruder = ShopMember::factory()->for($this->otherShop)->owner()->create()->user;
        $customer = Customer::factory()->for($this->shop)->create();

        Livewire::actingAs($intruder)->test(CustomerIndex::class, ['shop' => $this->shop])->assertForbidden();
        Livewire::actingAs($intruder)->test(ShowCustomer::class, ['shop' => $this->shop, 'customer' => $customer])->assertForbidden();
    });
});
