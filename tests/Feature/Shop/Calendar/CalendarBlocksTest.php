<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Calendar\CalendarPage;
use App\Models\Closure;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Closures and time off drawn on the shop calendar (CalendarBlocks, CalendarPage::blocks): closures for
 * everyone; a member's time off only when the calendar shows that member alone; reasons of time off
 * never shown; nothing from other shops.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-04 08:00:00');

    $this->shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Titolare']);
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco']);
    $this->viewerMember = ShopMember::factory()->for($this->shop)->staff()
        ->withPermissions([StaffPermission::ViewAllCalendars])->create(['display_name' => 'Giulia']);

    Closure::factory()->for($this->shop)->holiday('2027-01-06', 'Epifania')->create();
    // Wednesday 13/01, 14:00–17:00 Rome (CET = UTC+1).
    TimeOff::factory()->forMember($this->staffMember)->create([
        'starts_at' => '2027-01-13 13:00:00', 'ends_at' => '2027-01-13 16:00:00', 'reason' => 'Visita medica',
    ]);

    $other = Shop::factory()->active()->create();
    Closure::factory()->for($other)->between('2027-01-07', '2027-01-08')->create(['reason' => 'Altro negozio']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** @return list<array<string, mixed>> */
function calendarBlocks(Testable $component, string $start = '2027-01-04', string $end = '2027-01-18'): array
{
    $blocks = null;
    $component->call('blocks', $start, $end)->assertReturned(function ($data) use (&$blocks) {
        $blocks = $data;

        return true;
    });

    return $blocks;
}

function calendarAs(ShopMember $member, string $filter = ''): Testable
{
    app(CurrentShop::class)->set($member->shop);

    return Livewire::actingAs($member->user)->test(CalendarPage::class, ['shop' => $member->shop])->set('member', $filter);
}

it('shows the shop closures over whole local days, labelled with the reason', function () {
    $blocks = calendarBlocks(calendarAs($this->ownerMember));

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0])->toMatchArray([
            'start' => '2027-01-06T00:00:00',
            'end' => '2027-01-07T00:00:00',
            'display' => 'background',
            'title' => __('calendar.blocks.closed_reason', ['reason' => 'Epifania']),
        ]);
});

it('shows a member\'s time off only when the calendar shows that member alone, without the reason', function () {
    $everyone = calendarBlocks(calendarAs($this->ownerMember));
    expect(collect($everyone)->pluck('id')->all())->not->toContain('time-off-'.TimeOff::query()->first()->id);

    $filtered = calendarBlocks(calendarAs($this->viewerMember, (string) $this->staffMember->id));
    $timeOff = collect($filtered)->first(fn (array $b): bool => str_starts_with($b['id'], 'time-off-'));
    expect($timeOff)->toMatchArray([
        'start' => '2027-01-13T14:00:00',
        'end' => '2027-01-13T17:00:00',
        'title' => __('calendar.blocks.time_off'),
    ])->and(json_encode($filtered))->not->toContain('Visita medica');

    // Staff who only see their own calendar get their own time off.
    $own = calendarBlocks(calendarAs($this->staffMember));
    expect(collect($own)->contains(fn (array $b): bool => str_starts_with($b['id'], 'time-off-')))->toBeTrue();
});

it('treats "everyone" as the only bookable member in a one-person shop', function () {
    $solo = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $owner = ShopMember::factory()->for($solo)->owner()->create();
    TimeOff::factory()->forMember($owner)->create(['starts_at' => '2027-01-12 08:00:00', 'ends_at' => '2027-01-12 11:00:00']);

    $blocks = calendarBlocks(calendarAs($owner));

    expect(collect($blocks)->contains(fn (array $b): bool => str_starts_with($b['id'], 'time-off-')))->toBeTrue();
});

it('never returns another shop\'s closures and rejects bad ranges', function () {
    $component = calendarAs($this->ownerMember);

    expect(json_encode(calendarBlocks($component)))->not->toContain('Altro negozio');

    $component->call('blocks', '2027-01-10', '2027-01-04')->assertStatus(422);
});
