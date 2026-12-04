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
    $blocks = array_values(array_filter(calendarBlocks(calendarAs($this->ownerMember)), fn (array $b): bool => str_starts_with($b['id'], 'closure-')));

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0])->toMatchArray([
            'start' => '2027-01-06T00:00:00',
            'end' => '2027-01-07T00:00:00',
            'display' => 'background',
            'title' => __('calendar.blocks.closed_reason', ['reason' => 'Epifania']),
        ]);
});

it('shows a time-range closure as a block on each visible day of its dates', function () {
    Closure::factory()->for($this->shop)->between('2027-01-17', '2027-01-19')->hours('13:00', '15:00')->create(['reason' => 'Pausa lunga']);

    $partial = collect(calendarBlocks(calendarAs($this->ownerMember)))
        ->filter(fn (array $b): bool => str_contains($b['title'], 'Pausa lunga'))
        ->values();

    // Visible range ends on 18/01 (exclusive): 17/01 only.
    expect($partial)->toHaveCount(1)
        ->and($partial[0])->toMatchArray(['start' => '2027-01-17T13:00:00', 'end' => '2027-01-17T15:00:00', 'display' => 'background']);

    expect(collect(calendarBlocks(calendarAs($this->ownerMember), '2027-01-18', '2027-01-25'))
        ->filter(fn (array $b): bool => str_contains($b['title'], 'Pausa lunga'))->pluck('start')->all())
        ->toBe(['2027-01-18T13:00:00', '2027-01-19T13:00:00']);
});

it('shades a member\'s time off when the calendar shows that member alone, and labels it with the name for everyone, never with the reason', function () {
    $everyone = collect(calendarBlocks(calendarAs($this->ownerMember)))->firstWhere('id', 'time-off-'.TimeOff::query()->first()->id);
    expect($everyone)->toMatchArray([
        'start' => '2027-01-13T14:00:00',
        'end' => '2027-01-13T17:00:00',
        'title' => __('calendar.unavailable.everyone_time_off', ['member' => 'Marco']),
        'classNames' => ['avanti-block', 'avanti-time-off-member'],
    ])->and(json_encode($everyone))->not->toContain('Visita medica');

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
