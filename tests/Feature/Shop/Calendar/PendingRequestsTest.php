<?php

declare(strict_types=1);

use App\Domain\Calendar\PendingRequests;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Calendar\CalendarPage;
use App\Livewire\Shop\Calendar\PendingRequestsList;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * Requests waiting for confirmation: navigation badge, list on the calendar and the dashboard, deep link
 * `?appuntamento=`. Only pending, not started, and only what the member may see (Appointment::visibleTo).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-10 09:00:00');

    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare']);
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco']);
    $this->staff = $this->staffMember->user;
    $this->viewerMember = ShopMember::factory()->for($this->shop)->staff()
        ->withPermissions([StaffPermission::ViewAllCalendars])->create(['display_name' => 'Giulia']);

    $this->ownersRequest = Appointment::factory()->forMember($this->ownerMember)->pending()->at('2027-01-12 09:30:00')->create(['service_name' => 'Taglio donna']);
    $this->staffRequest = Appointment::factory()->forMember($this->staffMember)->pending()->at('2027-01-13 15:00:00')->create(['service_name' => 'Barba']);
    // Not requests: already started, or already answered.
    Appointment::factory()->forMember($this->ownerMember)->pending()->at('2027-01-10 08:00:00')->create();
    Appointment::factory()->forMember($this->ownerMember)->at('2027-01-14 10:00:00')->create();

    // Another shop's request never shows up.
    $other = Shop::factory()->active()->create();
    Appointment::factory()->forMember(ShopMember::factory()->for($other)->owner()->create())->pending()->at('2027-01-12 10:00:00')->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('lists future pending requests the member may see, soonest first', function () {
    $ids = fn (ShopMember $viewer): array => PendingRequests::query($viewer)->pluck('id')->all();

    expect($ids($this->ownerMember))->toBe([$this->ownersRequest->id, $this->staffRequest->id])
        ->and($ids($this->viewerMember))->toBe([$this->ownersRequest->id, $this->staffRequest->id])
        ->and($ids($this->staffMember))->toBe([$this->staffRequest->id]);
});

it('shows the count as a badge on "Richieste" on every shop page', function () {
    $this->actingAs($this->owner)->get(route('shop.dashboard', $this->shop))
        ->assertOk()
        ->assertSee('data-test="nav-badge"', false)
        ->assertSee(trans_choice('calendar.pending.nav_badge', 2, ['count' => 2]));

    $this->actingAs($this->staff)->get(route('shop.customers.index', $this->shop))
        ->assertOk()
        ->assertSee(trans_choice('calendar.pending.nav_badge', 1, ['count' => 1]));
});

it('renders the list on the calendar and the dashboard, and nothing without requests', function () {
    $this->actingAs($this->owner)->get(route('shop.calendar.index', $this->shop))
        ->assertOk()
        ->assertSeeLivewire(PendingRequestsList::class)
        ->assertSee(trans_choice('calendar.pending.title', 2, ['count' => 2]));

    app(CurrentShop::class)->set($this->shop);

    Livewire::actingAs($this->owner)->test(PendingRequestsList::class, ['shop' => $this->shop])
        ->assertSee('Taglio donna')
        ->assertSee('Barba')
        ->assertSee('appuntamento='.$this->ownersRequest->ulid, false)
        ->assertDispatched('pending-requests-count', count: 2);

    Appointment::query()->withoutGlobalScopes()->whereKey([$this->ownersRequest->id, $this->staffRequest->id])
        ->update(['status' => AppointmentStatus::Confirmed->value]);

    Livewire::actingAs($this->owner)->test(PendingRequestsList::class, ['shop' => $this->shop])
        ->assertDontSee('data-test="pending-requests"', false)
        ->assertDispatched('pending-requests-count', count: 0);
});

it('keeps the banner compact: SHOWN rows, a link to every request and a collapse toggle', function () {
    app(CurrentShop::class)->set($this->shop);

    Livewire::actingAs($this->owner)->test(PendingRequestsList::class, ['shop' => $this->shop])
        ->assertSee(__('calendar.pending.see_all', ['count' => 2]))
        ->assertSee(route('shop.requests.index', $this->shop), false)
        ->assertDontSee('data-test="pending-requests-toggle"', false);

    foreach (range(1, 10) as $day) {
        Appointment::factory()->forMember($this->ownerMember)->pending()->at(sprintf('2027-02-%02d 10:00:00', $day))->create(['service_name' => 'Più avanti '.$day]);
    }

    Livewire::actingAs($this->owner)->test(PendingRequestsList::class, ['shop' => $this->shop])
        ->assertSee(trans_choice('calendar.pending.title', 12, ['count' => 12]))
        ->assertSee(__('calendar.pending.see_all', ['count' => 12]))
        ->assertSee('data-test="pending-requests-toggle"', false)
        ->assertSee(trans_choice('calendar.pending.more', 12 - PendingRequestsList::SHOWN, ['count' => 12 - PendingRequestsList::SHOWN]))
        ->assertSee('Più avanti 1')
        ->assertDontSee('Più avanti 2');
});

it('confirms a request from the banner, only when the member may change it', function () {
    app(CurrentShop::class)->set($this->shop);
    Notification::fake();

    Livewire::actingAs($this->viewerMember->user)->test(PendingRequestsList::class, ['shop' => $this->shop])
        ->assertSee('Barba')
        ->assertDontSee('data-test="pending-confirm"', false)
        ->call('confirm', $this->staffRequest->ulid)
        ->assertForbidden();

    Livewire::actingAs($this->owner)->test(PendingRequestsList::class, ['shop' => $this->shop])
        ->assertSee('data-test="pending-confirm"', false)
        ->call('confirm', $this->ownersRequest->ulid)
        ->assertDispatched('toast', type: 'success')
        ->assertDispatched('calendar-refresh')
        ->assertDispatched('pending-requests-count', count: 1);

    expect($this->ownersRequest->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and($this->staffRequest->fresh()->status)->toBe(AppointmentStatus::Pending);
});

it('refreshes the calendar when a new request arrives while it is open', function () {
    app(CurrentShop::class)->set($this->shop);
    $list = Livewire::actingAs($this->owner)->test(PendingRequestsList::class, ['shop' => $this->shop, 'inCalendar' => true])
        ->assertNotDispatched('calendar-refresh');

    Appointment::factory()->forMember($this->ownerMember)->pending()->at('2027-01-15 09:00:00')->create();

    $list->call('refresh')->assertDispatched('calendar-refresh');
});

it('opens the appointment from ?appuntamento= (valid ULIDs only; the panel authorises)', function () {
    app(CurrentShop::class)->set($this->shop);

    Livewire::actingAs($this->owner)->withQueryParams(['appuntamento' => $this->ownersRequest->ulid])
        ->test(CalendarPage::class, ['shop' => $this->shop])
        ->assertDispatched('open-appointment', ulid: $this->ownersRequest->ulid);

    Livewire::actingAs($this->owner)->withQueryParams(['appuntamento' => 'not-a-ulid'])
        ->test(CalendarPage::class, ['shop' => $this->shop])
        ->assertNotDispatched('open-appointment');
});
