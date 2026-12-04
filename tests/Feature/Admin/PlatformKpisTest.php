<?php

declare(strict_types=1);

use App\Domain\Admin\PlatformKpis;
use App\Enums\AppointmentStatus;
use App\Enums\ShopStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * One shop with one member/service/customer; appointments placed with explicit UTC instants.
 */
function kpiAppointment(string $startsAtUtc, AppointmentStatus $status = AppointmentStatus::Confirmed): Appointment
{
    $member = test()->kpiMember;

    return Appointment::factory()
        ->forMember($member)
        ->forService(test()->kpiService)
        ->forCustomer(test()->kpiCustomer)
        ->at($startsAtUtc)
        ->status($status)
        ->create();
}

beforeEach(function () {
    $shop = Shop::factory()->published()->create();
    $this->kpiMember = ShopMember::factory()->for($shop)->owner()->create();
    $this->kpiService = Service::factory()->for($shop)->create();
    $this->kpiCustomer = Customer::factory()->for($shop)->forUser($this->kpiMember->user)->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('counts shops by status, published shops and customers', function () {
    Shop::factory()->create();                                   // draft
    Shop::factory()->suspended()->create(['is_published' => true]);
    Shop::factory()->active()->create();                         // active, not published
    Shop::factory()->published()->create()->delete();            // soft-deleted: ignored

    $other = Shop::factory()->active()->create();
    $registered = User::factory()->create();
    Customer::factory()->for($other)->forUser($registered)->create();
    Customer::factory()->for($other)->forUser($this->kpiMember->user)->create(); // same account, second shop
    Customer::factory()->for($other)->create(['phone' => '+393331112233', 'email' => null]);  // guest
    Customer::factory()->for($other)->create(['phone' => null, 'email' => 'ospite@esempio.test']);
    Customer::factory()->for($other)->create(['phone' => null, 'email' => null]);            // anonymised (GDPR)
    Customer::factory()->for($other)->create()->delete();                                  // soft-deleted

    $kpis = PlatformKpis::compute();

    expect($kpis['shops'])->toBe(['total' => 5, 'active' => 3, 'draft' => 1, 'suspended' => 1, 'published' => 1])
        ->and($kpis['customers'])->toBe(['total' => 4, 'registered' => 2, 'guests' => 2]);
});

it('counts appointments in the Europe/Rome week and month, cancellations apart', function () {
    // Thursday 03/12/2026 12:00 local. Week: Mon 30/11 00:00 → Mon 07/12 00:00 local (CET, UTC+1).
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 11:00:00', 'UTC'));

    kpiAppointment('2026-11-29 22:30:00');                                        // Sun 29/11 23:30 local: previous week, November
    kpiAppointment('2026-11-29 23:30:00', AppointmentStatus::Completed);          // Mon 30/11 00:30 local: this week, November
    kpiAppointment('2026-11-30 23:00:00', AppointmentStatus::NoShow);             // Tue 01/12 00:00 local: week + month
    kpiAppointment('2026-12-03 09:00:00', AppointmentStatus::Pending);            // week + month
    kpiAppointment('2026-12-03 10:00:00', AppointmentStatus::CancelledByCustomer); // cancelled, week + month
    kpiAppointment('2026-12-06 22:30:00');                                        // Sun 06/12 23:30 local: last minute of the week
    kpiAppointment('2026-12-06 23:00:00', AppointmentStatus::CancelledByShop);    // Mon 07/12 00:00 local: next week, December
    kpiAppointment('2026-12-31 22:59:00');                                        // Thu 31/12 23:59 local: month
    kpiAppointment('2026-12-31 23:00:00');                                        // 01/01/2027 local: outside

    $kpis = PlatformKpis::compute();

    expect($kpis['appointments'])->toBe(['week' => 4, 'week_cancelled' => 1, 'month' => 4, 'month_cancelled' => 2]);
});

it('uses the real length of a DST week', function () {
    // Week Mon 23/03/2026 → Mon 30/03/2026 local; summer time starts on Sunday 29/03, so the week
    // ends at 22:00 UTC (not 23:00 as 7 × 24 h from the CET start would say).
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-25 10:00:00', 'UTC'));

    kpiAppointment('2026-03-22 22:59:00');  // Sun 22/03 23:59 CET: previous week
    kpiAppointment('2026-03-22 23:00:00');  // Mon 23/03 00:00 CET: first minute
    kpiAppointment('2026-03-29 21:30:00');  // Sun 29/03 23:30 CEST: last half hour
    kpiAppointment('2026-03-29 22:00:00');  // Mon 30/03 00:00 CEST: next week

    expect(PlatformKpis::compute()['appointments']['week'])->toBe(2);

    // Autumn: the week of Sunday 25/10/2026 lasts 169 hours.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-21 10:00:00', 'UTC'));

    kpiAppointment('2026-10-25 22:30:00');  // Sun 25/10 23:30 CET: still this week
    kpiAppointment('2026-10-25 23:00:00');  // Mon 26/10 00:00 CET: next week

    expect(PlatformKpis::compute()['appointments']['week'])->toBe(1);
});

it('computes the no-show rate over the last 30 days', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 11:00:00', 'UTC'));

    expect(PlatformKpis::compute()['no_show'])->toBe(['rate' => null, 'no_show' => 0, 'completed' => 0]);

    kpiAppointment('2026-11-10 09:00:00', AppointmentStatus::Completed);
    kpiAppointment('2026-11-20 09:00:00', AppointmentStatus::Completed);
    kpiAppointment('2026-11-21 09:00:00', AppointmentStatus::Completed);
    kpiAppointment('2026-12-01 09:00:00', AppointmentStatus::NoShow);
    kpiAppointment('2026-12-02 09:00:00', AppointmentStatus::CancelledByCustomer); // not in the rate
    kpiAppointment('2026-10-01 09:00:00', AppointmentStatus::NoShow);               // older than 30 days

    expect(PlatformKpis::compute()['no_show'])->toBe(['rate' => 25.0, 'no_show' => 1, 'completed' => 3]);
});

it('counts the users registered this week', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 11:00:00', 'UTC'));
    $before = User::query()->count();

    User::factory()->create(['created_at' => '2026-11-29 22:59:00']); // Sun 23:59 local: last week
    User::factory()->create(['created_at' => '2026-11-29 23:00:00']); // Mon 00:00 local
    User::factory()->create(['created_at' => '2026-12-02 08:00:00']);
    User::factory()->create(['created_at' => '2026-12-02 08:00:00'])->delete();

    // The fixture users were created "now" (this week) too.
    expect(PlatformKpis::compute()['new_users_week'])->toBe($before + 2);
});

it('caches the KPIs for 5 minutes', function () {
    Cache::flush();
    $first = PlatformKpis::cached();

    Shop::factory()->create();

    expect(PlatformKpis::cached())->toBe($first);

    PlatformKpis::forget();

    expect(PlatformKpis::cached()['shops']['total'])->toBe($first['shops']['total'] + 1);
});

it('shows the KPIs on the admin home in Italian', function () {
    Cache::flush();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 11:00:00', 'UTC'));
    kpiAppointment('2026-12-01 09:00:00', AppointmentStatus::NoShow);
    kpiAppointment('2026-12-02 09:00:00', AppointmentStatus::Completed);
    Shop::factory()->state(['status' => ShopStatus::Suspended])->create();

    $this->actingAs(User::factory()->superAdmin()->create())
        ->get('/admin')
        ->assertOk()
        ->assertSee(__('admin.kpis.heading'))
        ->assertSee(__('admin.kpis.shops_active'))
        ->assertSee('1 / 2')
        ->assertSee(__('admin.kpis.shops_breakdown', ['draft' => 0, 'suspended' => 1]))
        ->assertSee(__('admin.kpis.appointments_week'))
        ->assertSee('50,0 %')
        ->assertSee(__('admin.kpis.no_show_rate', ['days' => 30]));
});
