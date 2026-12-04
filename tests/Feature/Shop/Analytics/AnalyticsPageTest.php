<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Analytics\AnalyticsPage;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * "Statistiche" (/gestione/{shop}/statistiche): owner only, filters in the URL, empty states, and no
 * data of another shop on the page.
 */

beforeEach(function () {
    // Thursday 15/04/2027 12:00 in Rome.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-04-15 10:00', 'UTC'));

    $this->shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare']);
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco']);

    $this->carla = Customer::factory()->for($this->shop)->create(['first_name' => 'Carla', 'last_name' => 'Neri']);
    $this->dario = Customer::factory()->for($this->shop)->create(['first_name' => 'Dario', 'last_name' => 'Galli']);

    // Carla: two visits with the owner in the last 30 days (€ 1.234,50 in total); Dario: one with Marco 100 days ago.
    foreach (['2027-04-01 08:00', '2027-04-08 08:00'] as $utc) {
        Appointment::factory()->forCustomer($this->carla)->forMember($this->ownerMember)->at($utc)
            ->status(AppointmentStatus::Completed)->state(['price_cents' => 61725, 'service_name' => 'Colore'])->create();
    }
    Appointment::factory()->forCustomer($this->dario)->forMember($this->staffMember)->at('2027-01-05 15:00')
        ->status(AppointmentStatus::Completed)->state(['price_cents' => 2500])->create();

});

afterEach(fn () => CarbonImmutable::setTestNow());

it('shows the owner the statistics of the last 30 days', function () {
    $this->actingAs($this->owner)->get(route('shop.analytics.index', $this->shop))
        ->assertOk()
        ->assertSeeLivewire(AnalyticsPage::class)
        ->assertSee(__('analytics.title'))
        ->assertSee('Dal 17/03/2027 al 15/04/2027')
        ->assertSee('€ 1.234,50')
        ->assertSee('Carla Neri')
        ->assertSee(route('shop.customers.show', [$this->shop, $this->carla]), false)
        ->assertSee(__('analytics.top.by_visits'))
        ->assertSee(__('analytics.busiest.title'))
        ->assertSee(__('analytics.services.title'));
});

it('lists the owner page in the sidebar for owners only, and links it from the dashboard', function () {
    $this->actingAs($this->owner)->get(route('shop.dashboard', $this->shop))
        ->assertOk()
        ->assertSee(route('shop.analytics.index', $this->shop), false)
        ->assertSee(__('ui.nav.analytics'));

    $this->actingAs($this->staffMember->user)->get(route('shop.dashboard', $this->shop))
        ->assertOk()
        ->assertDontSee(route('shop.analytics.index', $this->shop), false);
});

it('is forbidden to staff, whatever their permissions', function (array $permissions) {
    $member = ShopMember::factory()->for($this->shop)->staff()->withPermissions($permissions)->create();

    $this->actingAs($member->user)->get(route('shop.analytics.index', $this->shop))->assertForbidden();
})->with([
    'default permissions' => [[StaffPermission::ManageCustomers]],
    'every permission' => [StaffPermission::cases()],
]);

it('hides the shop from non-members and owners of other shops (404)', function () {
    $outsider = User::factory()->create();
    $otherOwner = ShopMember::factory()->for(Shop::factory()->active()->create())->owner()->create()->user;

    $this->actingAs($outsider)->get(route('shop.analytics.index', $this->shop))->assertNotFound();
    $this->actingAs($otherOwner)->get(route('shop.analytics.index', $this->shop))->assertNotFound();
});

it('rejects the Livewire component for staff even when mounted directly', function () {
    Livewire::actingAs($this->staffMember->user)->test(AnalyticsPage::class, ['shop' => $this->shop])->assertForbidden();
});

it('switches to a longer period', function () {
    Livewire::actingAs($this->owner)->test(AnalyticsPage::class, ['shop' => $this->shop])
        ->set('period', '365')
        ->assertSet('from', '')
        ->assertSee('Dal 16/04/2026 al 15/04/2027')
        ->assertViewHas('report', fn ($report): bool => $report->summary['visits'] === 3 && $report->summary['customers'] === 2);
});

it('filters by member', function () {
    Livewire::actingAs($this->owner)->test(AnalyticsPage::class, ['shop' => $this->shop])
        ->set('period', '365')
        ->set('member', (string) $this->staffMember->id)
        ->assertSee('Dal 16/04/2026 al 15/04/2027 · Marco')
        ->assertViewHas('report', fn ($report): bool => $report->summary['visits'] === 1 && $report->summary['revenue_cents'] === 2500);
});

it('ignores a member of another shop and unknown thresholds', function () {
    $foreign = ShopMember::factory()->for(Shop::factory()->active()->create())->owner()->create();

    Livewire::actingAs($this->owner)->test(AnalyticsPage::class, ['shop' => $this->shop])
        ->set('member', (string) $foreign->id)
        ->set('lapsedDays', '7')
        ->assertViewHas('memberName', fn ($name): bool => $name === null)
        ->assertViewHas('report', fn ($report): bool => $report->summary['visits'] === 2 && $report->lapsedThresholdDays === 60);
});

it('accepts a custom period and explains an invalid one', function () {
    $component = Livewire::actingAs($this->owner)->test(AnalyticsPage::class, ['shop' => $this->shop])
        ->set('period', 'personalizzato')
        ->assertSet('from', '2027-03-17')
        ->assertSet('to', '2027-04-15')
        ->set('from', '2027-04-05')
        ->assertSee('Dal 05/04/2027 al 15/04/2027')
        ->assertViewHas('report', fn ($report): bool => $report->summary['visits'] === 1);

    $component->set('to', '2027-04-20')
        ->assertHasErrors('customPeriod')
        ->assertSee(__('analytics.period.errors.future'))
        ->assertSee('Dal 17/03/2027 al 15/04/2027');

    $component->set('from', '2025-01-01')->set('to', '2027-04-01')
        ->assertSee(__('analytics.period.errors.too_long', ['days' => 366]));
});

it('reads the filters from the URL', function () {
    $this->actingAs($this->owner)
        ->get(route('shop.analytics.index', ['shop' => $this->shop, 'periodo' => 'personalizzato', 'dal' => '2027-01-01', 'al' => '2027-01-31']))
        ->assertOk()
        ->assertSee('Dal 01/01/2027 al 31/01/2027')
        ->assertSee('Dario Galli')
        ->assertDontSee('Carla Neri');
});

it('shows an empty state for a period without visits, and still the lapsed customers', function () {
    Livewire::actingAs($this->owner)->test(AnalyticsPage::class, ['shop' => $this->shop])
        ->set('period', 'personalizzato')
        ->set('from', '2026-06-01')
        ->set('to', '2026-06-30')
        ->assertSee(__('analytics.empty.title'))
        ->assertSee(__('analytics.empty.calendar'))
        ->assertDontSee(__('analytics.top.by_visits'))
        ->assertSee(__('analytics.lapsed.title'))
        ->assertSee('Dario Galli'); // last visit 100 days ago
});

it('shows the lapsed empty state when everyone came recently', function () {
    Livewire::actingAs($this->owner)->test(AnalyticsPage::class, ['shop' => $this->shop])
        ->set('lapsedDays', '180')
        ->assertSee(__('analytics.lapsed.empty'))
        ->assertSee(__('analytics.lapsed.empty_hint', ['days' => 180]));
});

it('shows a brand-new shop only empty states', function () {
    $shop = Shop::factory()->active()->create();
    $owner = ShopMember::factory()->for($shop)->owner()->create()->user;

    $this->actingAs($owner)->get(route('shop.analytics.index', $shop))
        ->assertOk()
        ->assertSee(__('analytics.empty.title'))
        ->assertSee(__('analytics.lapsed.empty'))
        ->assertDontSee('Carla Neri');
});

it('never shows another shop\'s customers or revenue', function () {
    $other = Shop::factory()->active()->create();
    $otherMember = ShopMember::factory()->for($other)->owner()->create();
    $zeno = Customer::factory()->for($other)->create(['first_name' => 'Zeno', 'last_name' => 'Estraneo']);
    Appointment::factory()->forCustomer($zeno)->forMember($otherMember)->at('2027-04-10 08:00')
        ->status(AppointmentStatus::Completed)->state(['price_cents' => 987654])->create();
    Appointment::factory()->forCustomer($zeno)->forMember($otherMember)->at('2026-12-10 08:00')
        ->status(AppointmentStatus::Completed)->create();

    $this->actingAs($this->owner)->get(route('shop.analytics.index', ['shop' => $this->shop, 'periodo' => '365']))
        ->assertOk()
        ->assertDontSee('Zeno Estraneo')
        ->assertDontSee('9.876,54');

    // The other shop's owner sees only their own data.
    $this->actingAs($otherMember->user)->get(route('shop.analytics.index', ['shop' => $other, 'periodo' => '365']))
        ->assertOk()
        ->assertSee('Zeno Estraneo')
        ->assertDontSee('Carla Neri')
        ->assertDontSee('Dario Galli');
});
