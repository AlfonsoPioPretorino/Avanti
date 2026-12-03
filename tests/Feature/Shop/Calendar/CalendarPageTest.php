<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Calendar\CalendarPage;
use App\Models\Appointment;
use App\Models\OpeningHour;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-10 09:00:00');

    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare', 'calendar_color' => '#C2372E']);
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco', 'calendar_color' => '#2F6FDE']);
    $this->staff = $this->staffMember->user;
    $this->viewerMember = ShopMember::factory()->for($this->shop)->staff()
        ->withPermissions([StaffPermission::ViewAllCalendars])->create(['display_name' => 'Giulia']);
    $this->viewer = $this->viewerMember->user;

    // Tuesday 12/01/2027, 10:30 Rome = 09:30 UTC.
    $this->ownerAppointment = Appointment::factory()->forMember($this->ownerMember)->at('2027-01-12 09:30:00', 45)->create(['service_name' => 'Taglio donna']);
    $this->staffAppointment = Appointment::factory()->forMember($this->staffMember)->pending()->at('2027-01-13 15:00:00')->create(['service_name' => 'Barba']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @return list<array<string, mixed>>
 */
function calendarEvents(Testable $component, string $start = '2027-01-11', string $end = '2027-01-18'): array
{
    $events = null;
    $component->call('events', $start, $end)->assertReturned(function ($data) use (&$events) {
        $events = $data;

        return true;
    });

    return $events;
}

it('shows the calendar to every member with the FullCalendar mount point', function (string $who) {
    $this->actingAs($this->{$who})->get(route('shop.calendar.index', $this->shop))
        ->assertOk()
        ->assertSee(__('calendar.title'))
        ->assertSee('shopCalendar', false)
        ->assertSeeLivewire(CalendarPage::class);
})->with(['owner', 'staff', 'viewer']);

it('hides the calendar from non-members, inactive members and other shops (404)', function () {
    $outsider = User::factory()->create();
    $inactive = ShopMember::factory()->for($this->shop)->inactive()->create()->user;
    $otherOwner = ShopMember::factory()->for(Shop::factory()->active()->create())->owner()->create()->user;

    foreach ([$outsider, $inactive, $otherOwner] as $user) {
        $this->actingAs($user)->get(route('shop.calendar.index', $this->shop))->assertNotFound();
    }
});

it('adds the calendar to the shop navigation', function () {
    $this->actingAs($this->staff)->get(route('shop.dashboard', $this->shop))
        ->assertSee(route('shop.calendar.index', $this->shop), false);
});

it('feeds wall-clock events in the shop timezone with staff colour and status', function () {
    $events = calendarEvents(Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop]));

    expect($events)->toHaveCount(2)
        ->and($events[0])->toMatchArray([
            'id' => $this->ownerAppointment->ulid,
            'title' => $this->ownerAppointment->customer->full_name,
            'start' => '2027-01-12T10:30:00',
            'end' => '2027-01-12T11:15:00',
            'editable' => true,
            'classNames' => ['avanti-event', 'avanti-status-confirmed'],
        ])
        ->and($events[0]['extendedProps'])->toMatchArray([
            'service' => 'Taglio donna',
            'member' => 'Titolare',
            'status' => 'confirmed',
            'statusLabel' => AppointmentStatus::Confirmed->label(),
        ])
        ->and($events[1])->toMatchArray(['start' => '2027-01-13T16:00:00', 'classNames' => ['avanti-event', 'avanti-status-pending']]);
});

it('only returns appointments overlapping the requested local days', function () {
    // Monday 11/01 00:15 Rome is still Sunday 10/01 in UTC: it belongs to the week of the 11th.
    $earlyMonday = Appointment::factory()->forMember($this->ownerMember)->at('2027-01-10 23:15:00')->create();
    // Monday 18/01 00:15 Rome: outside [11/01, 18/01).
    Appointment::factory()->forMember($this->ownerMember)->at('2027-01-17 23:15:00')->create();
    Appointment::factory()->forMember($this->ownerMember)->at('2027-02-01 10:00:00')->create();

    $component = Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop]);

    expect(array_column(calendarEvents($component), 'id'))
        ->toBe([$earlyMonday->ulid, $this->ownerAppointment->ulid, $this->staffAppointment->ulid])
        ->and(calendarEvents($component, '2027-01-12', '2027-01-13'))->toHaveCount(1);
});

it('renders appointments on DST days at their local wall-clock time', function () {
    // Sunday 28/03/2027 (spring forward): 09:00 Rome = 07:00 UTC. Sunday 31/10/2027: 09:00 Rome = 08:00 UTC.
    $spring = Appointment::factory()->forMember($this->ownerMember)->at('2027-03-28 07:00:00', 60)->create();
    $autumn = Appointment::factory()->forMember($this->ownerMember)->at('2027-10-31 08:00:00', 60)->create();

    $component = Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop]);

    expect(calendarEvents($component, '2027-03-28', '2027-03-29'))->sequence(
        fn ($event) => $event->toMatchArray(['id' => $spring->ulid, 'start' => '2027-03-28T09:00:00', 'end' => '2027-03-28T10:00:00']),
    )->and(calendarEvents($component, '2027-10-31', '2027-11-01'))->sequence(
        fn ($event) => $event->toMatchArray(['id' => $autumn->ulid, 'start' => '2027-10-31T09:00:00', 'end' => '2027-10-31T10:00:00']),
    );
});

it('hides cancelled appointments unless asked', function () {
    $cancelled = Appointment::factory()->forMember($this->ownerMember)->status(AppointmentStatus::CancelledByCustomer)->at('2027-01-14 10:00:00')->create();

    $component = Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop]);
    expect(array_column(calendarEvents($component), 'id'))->not->toContain($cancelled->ulid);

    $events = collect(calendarEvents($component->set('showCancelled', true)))->keyBy('id');
    expect($events)->toHaveKey($cancelled->ulid)
        ->and($events[$cancelled->ulid]['classNames'])->toBe(['avanti-event', 'avanti-status-cancelled'])
        ->and($events[$cancelled->ulid]['editable'])->toBeFalse();
});

it('shows staff only their own appointments, whatever filter they send', function () {
    $component = Livewire::actingAs($this->staff)->test(CalendarPage::class, ['shop' => $this->shop])
        ->assertSet('member', (string) $this->staffMember->id)
        ->assertDontSee(__('calendar.filters.all'));

    expect(array_column(calendarEvents($component), 'id'))->toBe([$this->staffAppointment->ulid]);

    $component->set('member', '');
    expect(array_column(calendarEvents($component), 'id'))->toBe([$this->staffAppointment->ulid]);

    $component->set('member', (string) $this->ownerMember->id);
    expect(array_column(calendarEvents($component), 'id'))->toBe([$this->staffAppointment->ulid]);
});

it('lets members with view_all_calendars see everyone or pick one member, read-only', function () {
    $component = Livewire::actingAs($this->viewer)->test(CalendarPage::class, ['shop' => $this->shop])
        ->assertSet('member', '')
        ->assertSee(['Titolare', 'Marco']);

    $events = calendarEvents($component);
    expect($events)->toHaveCount(2)
        ->and(array_column($events, 'editable'))->toBe([false, false]);

    $component->set('member', (string) $this->staffMember->id)->assertDispatched('calendar-hours');
    expect(array_column(calendarEvents($component), 'id'))->toBe([$this->staffAppointment->ulid]);
});

it('marks only manageable active appointments as editable', function () {
    $component = Livewire::actingAs($this->staff)->test(CalendarPage::class, ['shop' => $this->shop]);
    expect(calendarEvents($component)[0]['editable'])->toBeTrue();

    $manager = ShopMember::factory()->for($this->shop)->staff()->withPermissions([StaffPermission::ManageAllAppointments])->create()->user;
    $events = calendarEvents(Livewire::actingAs($manager)->test(CalendarPage::class, ['shop' => $this->shop]));
    expect(array_column($events, 'editable'))->toBe([true, true]);
});

it('rejects a member filter from another shop', function () {
    $foreign = ShopMember::factory()->for(Shop::factory()->active()->create())->create();

    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->set('member', (string) $foreign->id)
        ->assertNotFound();
});

it('never leaks appointments of another shop', function () {
    $otherShop = Shop::factory()->active()->create();
    Appointment::factory()->forMember(ShopMember::factory()->for($otherShop)->owner()->create())->at('2027-01-12 09:30:00')->create();

    $events = calendarEvents(Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop]));

    expect($events)->toHaveCount(2);
});

it('rejects invalid or oversized ranges', function (string $start, string $end) {
    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('events', $start, $end)
        ->assertStatus(422);
})->with([
    ['ieri', '2027-01-18'],
    ['2027-01-18', '2027-01-11'],
    ['2027-01-01', '2027-12-31'],
]);

it('loads the feed with a constant number of queries', function () {
    Appointment::factory()->count(5)->forMember($this->staffMember)->at('2027-01-14 10:00:00')->create();
    $component = Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop]);

    DB::enableQueryLog();
    calendarEvents($component);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBeLessThanOrEqual(8);
});

it('uses the shop opening hours as business hours and the selected member hours when filtered', function () {
    OpeningHour::factory()->for($this->shop)->on(2, '09:00', '19:00')->create();
    $this->staffMember->workingHours()->forceCreate(['shop_id' => $this->shop->id, 'day_of_week' => 3, 'starts_at' => '14:00', 'ends_at' => '18:00']);

    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->assertViewHas('config', fn (array $config): bool => $config['businessHours'] === [['daysOfWeek' => [2], 'startTime' => '09:00', 'endTime' => '19:00']]
            && $config['slotMinTime'] === '08:00:00' && $config['slotMaxTime'] === '20:00:00' && $config['timezone'] === 'Europe/Rome')
        ->set('member', (string) $this->staffMember->id)
        ->assertDispatched('calendar-hours', businessHours: [['daysOfWeek' => [3], 'startTime' => '14:00', 'endTime' => '18:00']], slotMinTime: '13:00:00', slotMaxTime: '19:00:00');
});

it('opens the manual booking dialog with ?nuovo=1', function () {
    Livewire::withQueryParams(['nuovo' => '1'])
        ->actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->assertDispatched('open-manual-booking');
});

it('does not open the manual booking dialog by default', function () {
    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->assertNotDispatched('open-manual-booking');
});

it('rejects moving another shop appointment (404) before touching the engine', function () {
    $foreign = Appointment::factory()->forMember(ShopMember::factory()->for(Shop::factory()->active()->create())->owner()->create())
        ->at('2027-01-12 09:30:00')->create();

    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('move', $foreign->ulid, '2027-01-12T12:00', null, true, true)
        ->assertNotFound();

    expect($foreign->fresh()->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-01-12 09:30');
});

it('forbids moving appointments the user may not manage', function (string $who) {
    Livewire::actingAs($this->{$who})->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('move', $this->ownerAppointment->ulid, '2027-01-12T12:00', null, false, false)
        ->assertForbidden();

    expect($this->ownerAppointment->fresh()->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-01-12 09:30');
})->with(['staff', 'viewer']);

it('refuses invalid times and durations on drop without calling the engine', function (string $start, ?string $end, string $message) {
    Livewire::actingAs($this->owner)->test(CalendarPage::class, ['shop' => $this->shop])
        ->call('move', $this->ownerAppointment->ulid, $start, $end, false, false)
        ->assertReturned(fn (array $result): bool => $result['status'] === 'error' && $result['message'] === __($message));
})->with([
    'garbage' => ['domani', null, 'calendar.errors.invalid_time'],
    'zero length' => ['2027-01-12T10:30', '2027-01-12T10:30', 'booking.errors.invalid_duration'],
    'too long' => ['2027-01-12T08:00', '2027-01-12T17:00', 'booking.errors.invalid_duration'],
]);
