<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Requests\RequestIndex;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * "Richieste da confermare" (/gestione/{shop}/richieste): paginated pending requests with quick
 * confirm / reject and bulk confirm, limited to what the member may see and change.
 */

beforeEach(function () {
    // Sunday 10/01/2027 10:00 in Rome.
    CarbonImmutable::setTestNow('2027-01-10 09:00:00');
    Notification::fake();

    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare']);
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco']);
    $this->staff = $this->staffMember->user;
    $this->viewerMember = ShopMember::factory()->for($this->shop)->staff()
        ->withPermissions([StaffPermission::ViewAllCalendars])->create(['display_name' => 'Giulia']);

    app(CurrentShop::class)->set($this->shop);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function pendingRequest(ShopMember $member, string $utc, string $service = 'Taglio'): Appointment
{
    return Appointment::factory()->forMember($member)->pending()->at($utc)->create(['service_name' => $service]);
}

it('is reachable from the shop navigation and lists the requests', function () {
    pendingRequest($this->ownerMember, '2027-01-12 09:30:00', 'Taglio donna');

    $this->actingAs($this->owner)->get(route('shop.requests.index', $this->shop))
        ->assertOk()
        ->assertSeeLivewire(RequestIndex::class)
        ->assertSee(__('ui.nav.requests'))
        ->assertSee('Taglio donna')
        ->assertSee(route('shop.requests.index', $this->shop), false);
});

it('paginates the requests 20 per page, soonest first', function () {
    foreach (range(1, 25) as $i) {
        pendingRequest($this->ownerMember, CarbonImmutable::parse('2027-01-11 08:00:00')->addHours($i)->toDateTimeString(), sprintf('Servizio %02d', $i));
    }

    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->assertSee('Servizio 01')
        ->assertSee('Servizio 20')
        ->assertDontSee('Servizio 21')
        ->assertSee(__('requests.page', ['current' => 1, 'last' => 2]))
        ->call('nextPage', 'pagina')
        ->assertSee('Servizio 21')
        ->assertSee('Servizio 25')
        ->assertDontSee('Servizio 20');
});

it('filters by member and by period', function () {
    pendingRequest($this->ownerMember, '2027-01-10 15:00:00', 'Oggi titolare');
    pendingRequest($this->staffMember, '2027-01-10 16:00:00', 'Oggi Marco');
    pendingRequest($this->staffMember, '2027-01-13 10:00:00', 'Prossima settimana Marco'); // Wednesday, next week

    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->set('member', (string) $this->staffMember->id)
        ->assertDontSee('Oggi titolare')
        ->assertSee('Oggi Marco')
        ->assertSee('Prossima settimana Marco')
        ->set('period', 'oggi')
        ->assertSee('Oggi Marco')
        ->assertDontSee('Prossima settimana Marco')
        ->set('member', '')
        ->set('period', 'settimana')
        ->assertSee('Oggi titolare')
        ->assertDontSee('Prossima settimana Marco');
});

it('shows staff without view_all_calendars only their own requests and ignores the member filter', function () {
    pendingRequest($this->ownerMember, '2027-01-12 09:00:00', 'Del titolare');
    pendingRequest($this->staffMember, '2027-01-12 10:00:00', 'Di Marco');

    Livewire::actingAs($this->staff)->test(RequestIndex::class, ['shop' => $this->shop])
        ->assertSee('Di Marco')
        ->assertDontSee('Del titolare')
        ->set('member', (string) $this->ownerMember->id)
        ->assertSee('Di Marco')
        ->assertDontSee('Del titolare');
});

it('confirms a request with the quick action', function () {
    $request = pendingRequest($this->ownerMember, '2027-01-12 09:00:00');

    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->call('confirm', $request->ulid)
        ->assertDispatched('toast', type: 'success')
        ->assertDispatched('calendar-refresh')
        ->assertDispatched('pending-requests-count', count: 0);

    expect($request->fresh()->status)->toBe(AppointmentStatus::Confirmed);
});

it('rejects a request with an optional reason (cancelled by the shop)', function () {
    $request = pendingRequest($this->ownerMember, '2027-01-12 09:00:00');

    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->call('askReject', $request->ulid)
        ->assertDispatched('open-modal', name: 'reject-request')
        ->set('rejectReason', 'Chiusura imprevista')
        ->call('reject')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success');

    expect($request->fresh())
        ->status->toBe(AppointmentStatus::CancelledByShop)
        ->cancellation_reason->toBe('Chiusura imprevista');
});

it('does not answer a request that is no longer pending', function () {
    $request = pendingRequest($this->ownerMember, '2027-01-12 09:00:00');
    $request->forceFill(['status' => AppointmentStatus::Confirmed])->save();

    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->call('askReject', $request->ulid)
        ->call('reject')
        ->assertDispatched('toast', type: 'error', message: __('requests.errors.already_answered'));

    expect($request->fresh()->status)->toBe(AppointmentStatus::Confirmed);
});

it('confirms the selected requests one by one and reports failures in one toast', function () {
    $first = pendingRequest($this->ownerMember, '2027-01-12 09:00:00');
    $second = pendingRequest($this->staffMember, '2027-01-12 10:00:00');
    $answered = pendingRequest($this->ownerMember, '2027-01-12 11:00:00');
    $answered->forceFill(['status' => AppointmentStatus::Confirmed])->save();

    $other = Shop::factory()->active()->create();
    $foreign = app(CurrentShop::class)->runAs($other, fn () => pendingRequest(ShopMember::factory()->for($other)->owner()->create(), '2027-01-12 12:00:00'));

    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->set('selected', [$first->ulid, $second->ulid, $answered->ulid, $foreign->ulid])
        ->call('confirmSelected')
        ->assertDispatched('toast', type: 'info', message: trans_choice('requests.toast.bulk_confirmed', 2, ['count' => 2]).' '.trans_choice('requests.toast.bulk_failed', 2, ['count' => 2]))
        ->assertSet('selected', []);

    expect($first->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and($second->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and(Appointment::query()->withoutGlobalScopes()->find($foreign->id)->status)->toBe(AppointmentStatus::Pending);
});

it('lets a viewer see colleagues\' requests but not answer them', function () {
    $request = pendingRequest($this->ownerMember, '2027-01-12 09:00:00', 'Del titolare');

    $component = Livewire::actingAs($this->viewerMember->user)->test(RequestIndex::class, ['shop' => $this->shop])
        ->assertSee('Del titolare')
        ->assertDontSee('data-test="request-confirm"', false);

    $component->call('confirm', $request->ulid)->assertForbidden();

    Livewire::actingAs($this->viewerMember->user)->test(RequestIndex::class, ['shop' => $this->shop])
        ->set('selected', [$request->ulid])
        ->call('confirmSelected')
        ->assertDispatched('toast', type: 'error');

    expect($request->fresh()->status)->toBe(AppointmentStatus::Pending);
});

it('forbids staff from answering a colleague\'s request', function () {
    $request = pendingRequest($this->ownerMember, '2027-01-12 09:00:00');

    Livewire::actingAs($this->staff)->test(RequestIndex::class, ['shop' => $this->shop])
        ->call('askReject', $request->ulid)
        ->assertForbidden();

    expect($request->fresh()->status)->toBe(AppointmentStatus::Pending);
});

it('rejects too many or malformed selections', function () {
    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->set('selected', array_map(fn () => (string) Str::ulid(), range(1, RequestIndex::PER_PAGE + 1)))
        ->call('confirmSelected')
        ->assertHasErrors('selected')
        ->set('selected', ['not-a-ulid'])
        ->call('confirmSelected')
        ->assertHasErrors('selected.0');
});

it('rejects the selected requests with one shared reason and reports failures in one toast', function () {
    $first = pendingRequest($this->ownerMember, '2027-01-12 09:00:00');
    $second = pendingRequest($this->staffMember, '2027-01-12 10:00:00');
    $answered = pendingRequest($this->ownerMember, '2027-01-12 11:00:00');
    $answered->forceFill(['status' => AppointmentStatus::Confirmed])->save();

    $other = Shop::factory()->active()->create();
    $foreign = app(CurrentShop::class)->runAs($other, fn () => pendingRequest(ShopMember::factory()->for($other)->owner()->create(), '2027-01-12 12:00:00'));

    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->set('selected', [$first->ulid, $second->ulid, $answered->ulid, $foreign->ulid])
        ->call('askRejectSelected')
        ->assertDispatched('open-modal', name: 'reject-selected')
        ->set('rejectReason', 'Imprevisto')
        ->call('rejectSelected')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'info', message: trans_choice('requests.toast.bulk_rejected', 2, ['count' => 2]).' '.trans_choice('requests.toast.bulk_reject_failed', 2, ['count' => 2]))
        ->assertDispatched('calendar-refresh')
        ->assertSet('selected', []);

    expect($first->fresh())->status->toBe(AppointmentStatus::CancelledByShop)->cancellation_reason->toBe('Imprevisto')
        ->and($second->fresh()->status)->toBe(AppointmentStatus::CancelledByShop)
        ->and($answered->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and(Appointment::query()->withoutGlobalScopes()->find($foreign->id)->status)->toBe(AppointmentStatus::Pending);
});

it('does not let a viewer reject colleagues\' requests in bulk', function () {
    $request = pendingRequest($this->ownerMember, '2027-01-12 09:00:00');

    Livewire::actingAs($this->viewerMember->user)->test(RequestIndex::class, ['shop' => $this->shop])
        ->set('selected', [$request->ulid])
        ->call('rejectSelected')
        ->assertDispatched('toast', type: 'error');

    expect($request->fresh()->status)->toBe(AppointmentStatus::Pending);
});

it('needs a selection before rejecting in bulk', function () {
    Livewire::actingAs($this->owner)->test(RequestIndex::class, ['shop' => $this->shop])
        ->call('askRejectSelected')
        ->assertDispatched('toast', type: 'error', message: __('requests.errors.none_selected'))
        ->assertNotDispatched('open-modal');
});
