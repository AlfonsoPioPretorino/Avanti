<?php

declare(strict_types=1);

use App\Actions\Hours\CreateTimeOff;
use App\Livewire\Shop\Hours\StaffTimeOff;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-03 10:00:00');

    $this->shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->member = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Marco']);
    $this->colleague = ShopMember::factory()->for($this->shop)->staff()->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * Raw UTC values as stored in the DB.
 *
 * @return list<array{0: string, 1: string}>
 */
function storedTimeOffs(ShopMember $member): array
{
    return DB::table('time_offs')->where('shop_member_id', $member->id)->orderBy('starts_at')
        ->get(['starts_at', 'ends_at'])
        ->map(fn ($row): array => [$row->starts_at, $row->ends_at])
        ->all();
}

it('stores time off entered in shop-local time as UTC and shows it back in local time', function () {
    Livewire::actingAs($this->owner)
        ->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->member])
        ->set('allDay', false)
        ->set('startDate', '2027-01-12')
        ->set('startTime', '14:00')
        ->set('endDate', '2027-01-12')
        ->set('endTime', '18:30')
        ->set('reason', 'Permesso')
        ->call('add')
        ->assertHasNoErrors()
        ->assertSee('dal 12/01/2027 14:00 al 12/01/2027 18:30')
        ->assertSee('Permesso');

    expect(storedTimeOffs($this->member))->toBe([['2027-01-12 13:00:00', '2027-01-12 17:30:00']])
        ->and(TimeOff::query()->first()->shop_id)->toBe($this->shop->id);
});

it('stores whole days from local midnight to the local midnight after the last day', function () {
    Livewire::actingAs($this->owner)
        ->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->member])
        ->set('startDate', '2027-07-05')
        ->set('endDate', '2027-07-09')
        ->call('add')
        ->assertHasNoErrors()
        ->assertSee('dal 05/07/2027 00:00 al 10/07/2027 00:00');

    expect(storedTimeOffs($this->member))->toBe([['2027-07-04 22:00:00', '2027-07-09 22:00:00']]);
});

it('handles the spring-forward day (2027-03-28, 02:00 -> 03:00)', function () {
    $action = app(CreateTimeOff::class);

    // 01:00-04:00 local is only two real hours.
    $offA = $action->handle($this->member, '2027-03-28', '01:00', '2027-03-28', '04:00');
    // 02:30 does not exist: moved forward by the gap to 03:30 CEST.
    $offB = $action->handle($this->member, '2027-03-28', '02:30', '2027-03-28', '05:00');
    // A whole day across the change lasts 23 hours.
    $offC = $action->wholeDays($this->colleague, '2027-03-28', '2027-03-28');

    expect([$offA->starts_at->toDateTimeString(), $offA->ends_at->toDateTimeString()])->toBe(['2027-03-28 00:00:00', '2027-03-28 02:00:00'])
        ->and($offA->ends_at->diffInMinutes($offA->starts_at, true))->toBe(120.0)
        ->and($offB->starts_at->toDateTimeString())->toBe('2027-03-28 01:30:00')
        ->and($offB->starts_at->setTimezone('Europe/Rome')->format('H:i'))->toBe('03:30')
        ->and([$offC->starts_at->toDateTimeString(), $offC->ends_at->toDateTimeString()])->toBe(['2027-03-27 23:00:00', '2027-03-28 22:00:00']);
});

it('handles the fall-back day (2027-10-31, 03:00 -> 02:00)', function () {
    $action = app(CreateTimeOff::class);

    // 02:30 happens twice: the earlier occurrence (CEST, UTC+2) is used.
    $offA = $action->handle($this->member, '2027-10-31', '02:30', '2027-10-31', '04:00');
    // A whole day across the change lasts 25 hours.
    $offB = $action->wholeDays($this->colleague, '2027-10-31', '2027-10-31');

    expect([$offA->starts_at->toDateTimeString(), $offA->ends_at->toDateTimeString()])->toBe(['2027-10-31 00:30:00', '2027-10-31 03:00:00'])
        ->and($offA->ends_at->diffInMinutes($offA->starts_at, true))->toBe(150.0)
        ->and($offB->ends_at->diffInHours($offB->starts_at, true))->toBe(25.0);
});

it('requires the end after the start', function () {
    Livewire::actingAs($this->owner)
        ->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->member])
        ->set('allDay', false)
        ->set('startDate', '2027-01-12')
        ->set('startTime', '18:00')
        ->set('endDate', '2027-01-12')
        ->set('endTime', '09:00')
        ->call('add')
        ->assertHasErrors(['endTime'])
        ->set('endDate', '2027-01-11')
        ->call('add')
        ->assertHasErrors(['endDate' => 'after_or_equal'])
        ->set('endDate', '2027-01-12')
        ->set('endTime', '9:00')
        ->call('add')
        ->assertHasErrors(['endTime' => 'regex']);

    expect(TimeOff::query()->count())->toBe(0);
});

it('deletes a time off of the member', function () {
    $timeOff = TimeOff::factory()->forMember($this->member)->create();

    Livewire::actingAs($this->owner)
        ->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->member])
        ->call('delete', $timeOff->id)
        ->assertOk();

    expect(TimeOff::query()->count())->toBe(0);
});

it('never deletes a time off of another shop or another member (404)', function () {
    $foreign = TimeOff::factory()->for(Shop::factory()->active())->create();
    $colleagueOff = TimeOff::factory()->forMember($this->colleague)->create();

    $component = Livewire::actingAs($this->owner)
        ->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->member]);

    $component->call('delete', $foreign->id)->assertNotFound();
    Livewire::actingAs($this->owner)
        ->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->member])
        ->call('delete', $colleagueOff->id)->assertNotFound();

    expect(TimeOff::query()->count())->toBe(2);
});

it('shows staff their own time off read-only and forbids other members', function () {
    TimeOff::factory()->forMember($this->member)->create(['reason' => 'Ferie']);
    $past = TimeOff::factory()->forMember($this->member)->create([
        'starts_at' => '2026-11-01 08:00:00', 'ends_at' => '2026-11-01 12:00:00', 'reason' => 'Passata',
    ]);
    $staff = $this->member->user;

    $this->actingAs($staff)
        ->get(route('shop.staff.time-off', ['shop' => $this->shop, 'member' => $this->member]))
        ->assertOk()
        ->assertSee('Ferie')
        ->assertDontSee('Passata')
        ->assertDontSee(__('hours.time_off.add'));

    $this->actingAs($staff)
        ->get(route('shop.staff.time-off', ['shop' => $this->shop, 'member' => $this->colleague]))
        ->assertForbidden();

    $component = fn () => Livewire::actingAs($staff)->test(StaffTimeOff::class, ['shop' => $this->shop, 'member' => $this->member]);
    $component()->set('startDate', '2027-01-12')->call('add')->assertForbidden();
    $component()->call('delete', $past->id)->assertForbidden();
});
