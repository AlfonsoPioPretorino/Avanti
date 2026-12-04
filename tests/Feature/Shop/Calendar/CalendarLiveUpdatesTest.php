<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Livewire\Shop\Calendar\CalendarPage;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Live updates of the shop calendar (CalendarPage::version, CalendarVersion): the fingerprint changes on
 * new bookings, edits and absences, never on other shops' changes, and staff restricted to their own
 * calendar only follow their own appointments.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-01-04 08:00:00');

    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create();
    app(CurrentShop::class)->set($this->shop);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** @return array{version: string, latestId: int} */
function calendarVersion(Testable $component): array
{
    $result = null;
    $component->call('version')->assertReturned(function ($data) use (&$result) {
        $result = $data;

        return true;
    });

    return $result;
}

it('passes the polling interval to the browser', function () {
    $this->actingAs($this->ownerMember->user)->get(route('shop.calendar.index', $this->shop))
        ->assertOk()
        ->assertSee('pollSeconds', false);
});

it('changes the fingerprint on a new booking, an edit and an absence, and reports the latest booking', function () {
    $component = Livewire::actingAs($this->ownerMember->user)->test(CalendarPage::class, ['shop' => $this->shop]);
    $before = calendarVersion($component);

    $appointment = Appointment::factory()->forMember($this->ownerMember)->at('2027-01-05 09:00:00')->create();
    $afterBooking = calendarVersion($component);

    expect($afterBooking['version'])->not->toBe($before['version'])
        ->and($afterBooking['latestId'])->toBe($appointment->id)
        ->and(calendarVersion($component))->toBe($afterBooking);

    CarbonImmutable::setTestNow('2027-01-04 08:01:00');
    $appointment->forceFill(['internal_note' => 'Spostato'])->save();
    $afterEdit = calendarVersion($component);
    expect($afterEdit['version'])->not->toBe($afterBooking['version']);

    TimeOff::factory()->forMember($this->staffMember)->create(['starts_at' => '2027-01-06 08:00:00', 'ends_at' => '2027-01-06 12:00:00']);
    expect(calendarVersion($component)['version'])->not->toBe($afterEdit['version']);
});

it('ignores other shops and, for staff pinned to their own calendar, colleagues', function () {
    $component = Livewire::actingAs($this->staffMember->user)->test(CalendarPage::class, ['shop' => $this->shop]);
    $before = calendarVersion($component);

    Appointment::factory()->forMember($this->ownerMember)->at('2027-01-05 09:00:00')->create();

    $other = Shop::factory()->active()->create();
    app(CurrentShop::class)->runAs($other, fn () => Appointment::factory()->forMember(ShopMember::factory()->for($other)->owner()->create())->at('2027-01-05 09:00:00')->create());

    expect(calendarVersion($component))->toBe($before);

    Appointment::factory()->forMember($this->staffMember)->at('2027-01-05 11:00:00')->create();
    expect(calendarVersion($component)['version'])->not->toBe($before['version']);
});
