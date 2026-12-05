<?php

declare(strict_types=1);

use App\Domain\Media\ImageProcessor;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Calendar\CalendarPage;
use App\Models\Appointment;
use App\Models\Closure;
use App\Models\OpeningHour;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Team view of the shop calendar (CalendarPage::team, App\Domain\Calendar\TeamDay): one local day, one
 * column per member, only for members who see every calendar; dropping a card on another column
 * reassigns it (CalendarPage::move with a member, AppointmentPolicy::reassign).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-10 09:00:00');

    $this->shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare', 'calendar_color' => '#C2372E', 'sort_order' => 1]);
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco', 'calendar_color' => '#2F6FDE', 'sort_order' => 2]);
    $this->viewerMember = ShopMember::factory()->for($this->shop)->staff()
        ->withPermissions([StaffPermission::ViewAllCalendars])->create(['display_name' => 'Giulia', 'sort_order' => 3]);

    // Tuesday 12/01/2027: shop open 09:00–19:00, Marco works 14:00–18:00 (own hours), the others inherit.
    OpeningHour::factory()->for($this->shop)->on(2, '09:00', '19:00')->create();
    WorkingHour::factory()->forMember($this->staffMember)->on(2, '14:00', '18:00')->create();

    // 10:30 Rome = 09:30 UTC (CET).
    $this->ownerAppointment = Appointment::factory()->forMember($this->ownerMember)->at('2027-01-12 09:30:00', 45)->create(['service_name' => 'Taglio donna']);
    $this->staffAppointment = Appointment::factory()->forMember($this->staffMember)->at('2027-01-12 14:00:00', 30)->create(['service_name' => 'Barba']);
    // Another day: not in the team view of the 12th.
    Appointment::factory()->forMember($this->staffMember)->at('2027-01-13 14:00:00')->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function teamCalendar(ShopMember $member): Testable
{
    app(CurrentShop::class)->set($member->shop);

    return Livewire::actingAs($member->user)->test(CalendarPage::class, ['shop' => $member->shop]);
}

/** @return array<string, mixed> */
function teamDay(Testable $component, string $date = '2027-01-12'): array
{
    $day = null;
    $component->call('team', $date)->assertReturned(function ($data) use (&$day) {
        $day = $data;

        return true;
    });

    return $day;
}

it('returns one column per active bookable member, in order, with their hours of that weekday', function () {
    ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Receptionist', 'is_bookable' => false]);
    ShopMember::factory()->for($this->shop)->staff()->inactive()->create(['display_name' => 'Ex collaboratore']);

    $day = teamDay(teamCalendar($this->ownerMember));

    expect($day['date'])->toBe('2027-01-12')
        ->and($day['columns'])->toBe([
            ['id' => $this->ownerMember->id, 'name' => 'Titolare', 'color' => '#C2372E', 'photo' => null, 'hours' => [['start' => '09:00', 'end' => '19:00']]],
            ['id' => $this->staffMember->id, 'name' => 'Marco', 'color' => '#2F6FDE', 'photo' => null, 'hours' => [['start' => '14:00', 'end' => '18:00']]],
            ['id' => $this->viewerMember->id, 'name' => 'Giulia', 'color' => $this->viewerMember->calendar_color ?? '#78716C', 'photo' => null, 'hours' => [['start' => '09:00', 'end' => '19:00']]],
        ])
        ->and($day['slotMinTime'])->toBe('08:00:00')
        ->and($day['slotMaxTime'])->toBe('20:00:00');
});

it('shows each member\'s photo: the staff photo first, else their own profile picture', function () {
    $this->ownerMember->user->forceFill(['avatar_path' => 'avatars/antonio.webp'])->save();
    $this->staffMember->user->forceFill(['avatar_path' => 'avatars/marco.webp'])->save();
    $this->staffMember->forceFill(['photo_path' => 'shops/x/staff/marco.webp'])->save();

    $photos = array_column(teamDay(teamCalendar($this->ownerMember))['columns'], 'photo', 'name');
    $images = app(ImageProcessor::class);

    expect($photos)->toBe([
        'Titolare' => $images->url('avatars/antonio.webp'),
        'Marco' => $images->url('shops/x/staff/marco.webp'),
        'Giulia' => null,
    ]);
});

it('feeds the day\'s appointments at local wall-clock time, tagged with their member', function () {
    $events = teamDay(teamCalendar($this->ownerMember))['events'];

    expect(array_column($events, 'id'))->toBe([$this->ownerAppointment->ulid, $this->staffAppointment->ulid])
        ->and($events[0])->toMatchArray(['start' => '2027-01-12T10:30:00', 'end' => '2027-01-12T11:15:00', 'editable' => true])
        ->and($events[0]['extendedProps']['memberId'])->toBe($this->ownerMember->id)
        ->and($events[1]['start'])->toBe('2027-01-12T15:00:00')
        ->and($events[1]['extendedProps']['memberId'])->toBe($this->staffMember->id);
});

it('keeps a column for a member who is no longer bookable but still has an appointment that day', function () {
    $this->staffMember->forceFill(['is_active' => false])->save();

    $day = teamDay(teamCalendar($this->ownerMember));

    expect(array_column($day['columns'], 'name'))->toBe(['Titolare', 'Marco', 'Giulia'])
        ->and(array_column($day['events'], 'id'))->toContain($this->staffAppointment->ulid);
});

it('draws closures for everyone and each member\'s time off in their own column, never the reason', function () {
    Closure::factory()->for($this->shop)->holiday('2027-01-12', 'Inventario')->create();
    TimeOff::factory()->forMember($this->staffMember)->create([
        'starts_at' => '2027-01-12 15:00:00', 'ends_at' => '2027-01-12 16:00:00', 'reason' => 'Visita medica',
    ]);
    $other = Shop::factory()->active()->create();
    Closure::factory()->for($other)->holiday('2027-01-12', 'Altro negozio')->create();

    $blocks = teamDay(teamCalendar($this->ownerMember))['blocks'];

    expect($blocks)->toHaveCount(2)
        ->and($blocks[0])->toMatchArray(['start' => '2027-01-12T00:00:00', 'end' => '2027-01-13T00:00:00', 'display' => 'background'])
        ->and($blocks[0])->not->toHaveKey('extendedProps.memberId')
        ->and($blocks[1])->toMatchArray(['start' => '2027-01-12T16:00:00', 'end' => '2027-01-12T17:00:00', 'title' => __('calendar.blocks.time_off')])
        ->and($blocks[1]['extendedProps']['memberId'])->toBe($this->staffMember->id)
        ->and(json_encode($blocks))->not->toContain('Visita medica')
        ->and(json_encode($blocks))->not->toContain('Altro negozio');
});

it('shows appointments on DST days at their local wall-clock time', function () {
    // Sunday 28/03/2027: clocks go forward at 02:00. 10:00 Rome = 08:00 UTC (CEST).
    $dst = Appointment::factory()->forMember($this->ownerMember)->at('2027-03-28 08:00:00', 60)->create();

    $events = teamDay(teamCalendar($this->ownerMember), '2027-03-28')['events'];

    expect($events)->toHaveCount(1)
        ->and($events[0]['id'])->toBe($dst->ulid)
        ->and($events[0]['start'])->toBe('2027-03-28T10:00:00')
        ->and($events[0]['end'])->toBe('2027-03-28T11:00:00');
});

it('lets members who view all calendars use it, read-only', function () {
    $events = teamDay(teamCalendar($this->viewerMember))['events'];

    expect($events)->toHaveCount(2)
        ->and(array_column($events, 'editable'))->toBe([false, false]);
});

it('is not available to staff who only see their own calendar', function () {
    teamCalendar($this->staffMember)
        ->assertViewHas('config', fn (array $config): bool => $config['teamView'] === false)
        ->call('team', '2027-01-12')
        ->assertForbidden();
});

it('is offered only with at least two bookable members', function () {
    teamCalendar($this->ownerMember)->assertViewHas('config', fn (array $config): bool => $config['teamView'] === true);

    $this->staffMember->forceFill(['is_bookable' => false])->save();
    $this->viewerMember->forceFill(['is_active' => false])->save();

    teamCalendar($this->ownerMember)->assertViewHas('config', fn (array $config): bool => $config['teamView'] === false);
});

it('rejects invalid dates', function (string $date) {
    teamCalendar($this->ownerMember)->call('team', $date)->assertStatus(422);
})->with(['garbage' => ['domani'], 'impossible' => ['2027-02-30'], 'with time' => ['2027-01-12T10:00']]);

it('never leaks appointments or members of another shop', function () {
    $foreignMember = ShopMember::factory()->for(Shop::factory()->active()->create())->owner()->create(['display_name' => 'Estraneo']);
    $foreign = Appointment::factory()->forMember($foreignMember)->at('2027-01-12 10:00:00')->create();

    $day = teamDay(teamCalendar($this->ownerMember));

    expect(array_column($day['events'], 'id'))->not->toContain($foreign->ulid)
        ->and(array_column($day['columns'], 'name'))->not->toContain('Estraneo');
});

it('hides cancelled appointments unless asked', function () {
    $cancelled = Appointment::factory()->forMember($this->ownerMember)->at('2027-01-12 12:00:00')->status(AppointmentStatus::CancelledByShop)->create();

    $component = teamCalendar($this->ownerMember);
    expect(array_column(teamDay($component)['events'], 'id'))->not->toContain($cancelled->ulid);

    $component->set('showCancelled', true);
    expect(array_column(teamDay($component)['events'], 'id'))->toContain($cancelled->ulid);
});

describe('dropping a card on another column', function () {
    it('reassigns the appointment to that member', function () {
        // 16:00 Rome: inside Marco's hours, after his own 15:00 appointment.
        teamCalendar($this->ownerMember)
            ->call('move', $this->ownerAppointment->ulid, '2027-01-12T16:00', null, true, false, $this->staffMember->id)
            ->assertReturned(fn (array $result): bool => $result['status'] === 'ok' && $result['message'] === __('calendar.moved_to', ['name' => 'Marco']));

        $fresh = $this->ownerAppointment->fresh();
        expect($fresh->shop_member_id)->toBe($this->staffMember->id)
            ->and($fresh->starts_at->utc()->format('Y-m-d H:i'))->toBe('2027-01-12 15:00')
            ->and($fresh->duration_minutes)->toBe(45);
    });

    it('just moves it when the member is the same', function () {
        teamCalendar($this->ownerMember)
            ->call('move', $this->ownerAppointment->ulid, '2027-01-12T12:00', null, true, false, $this->ownerMember->id)
            ->assertReturned(fn (array $result): bool => $result['status'] === 'ok' && $result['message'] === __('calendar.moved'));

        expect($this->ownerAppointment->fresh()->shop_member_id)->toBe($this->ownerMember->id);
    });

    it('still asks for confirmation when the colleague is busy', function () {
        teamCalendar($this->ownerMember)
            ->call('move', $this->ownerAppointment->ulid, '2027-01-12T15:00', null, false, false, $this->staffMember->id)
            ->assertReturned(fn (array $result): bool => $result['status'] === 'conflicts' && $result['overlap'] === true);

        expect($this->ownerAppointment->fresh()->shop_member_id)->toBe($this->ownerMember->id);
    });

    it('rejects a member of another shop (404) without touching the appointment', function () {
        $foreignMember = ShopMember::factory()->for(Shop::factory()->active()->create())->owner()->create();

        teamCalendar($this->ownerMember)
            ->call('move', $this->ownerAppointment->ulid, '2027-01-12T15:00', null, true, false, $foreignMember->id)
            ->assertNotFound();

        expect($this->ownerAppointment->fresh()->shop_member_id)->toBe($this->ownerMember->id);
    });

    it('forbids handing an appointment to a colleague without the right to manage theirs', function () {
        // Marco may manage his own appointments, not Giulia's calendar.
        teamCalendar($this->staffMember)
            ->call('move', $this->staffAppointment->ulid, '2027-01-12T15:00', null, true, false, $this->viewerMember->id)
            ->assertForbidden();

        expect($this->staffAppointment->fresh()->shop_member_id)->toBe($this->staffMember->id);
    });
});

it('loads a day with a constant number of queries, however big the team', function () {
    $component = teamCalendar($this->ownerMember);
    $count = function () use ($component): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        teamDay($component);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $small = $count();
    foreach (range(1, 5) as $i) {
        $member = ShopMember::factory()->for($this->shop)->staff()->create();
        WorkingHour::factory()->forMember($member)->on(2, '10:00', '12:00')->create();
        Appointment::factory()->forMember($member)->at('2027-01-12 09:00:00')->create();
    }

    expect($count())->toBe($small);
});
