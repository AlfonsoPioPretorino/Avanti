<?php

declare(strict_types=1);

use App\Domain\Dashboard\ShopDashboardSummary;
use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Dashboard;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Gino']);
    $this->colleague = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Carla']);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

/**
 * @param  string  $utc  start time in UTC
 */
function dashboardAppointment(ShopMember $member, string $utc, AppointmentStatus $status = AppointmentStatus::Confirmed, string $service = 'Taglio'): Appointment
{
    return Appointment::factory()->forMember($member)->at($utc)->status($status)->state(['service_name' => $service])->create();
}

/**
 * @return list<string>
 */
function todayServices(ShopDashboardSummary $summary): array
{
    return $summary->today->pluck('service_name')->all();
}

describe('today', function () {
    it('uses the shop-local day (23:30 local belongs to that day)', function () {
        // Tuesday 12/01/2027, winter time (UTC+1).
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12 10:00', 'UTC'));

        dashboardAppointment($this->staff, '2027-01-11 22:30', service: 'Ieri 23:30');
        dashboardAppointment($this->staff, '2027-01-11 23:30', service: 'Oggi 00:30');
        dashboardAppointment($this->staff, '2027-01-12 08:00', AppointmentStatus::Completed, 'Oggi 09:00 completato');
        dashboardAppointment($this->staff, '2027-01-12 09:00', AppointmentStatus::NoShow, 'Oggi 10:00 assente');
        dashboardAppointment($this->staff, '2027-01-12 13:00', AppointmentStatus::CancelledByCustomer, 'Oggi annullato');
        dashboardAppointment($this->colleague, '2027-01-12 14:00', AppointmentStatus::Pending, 'Oggi 15:00 da confermare');
        dashboardAppointment($this->staff, '2027-01-12 22:30', service: 'Oggi 23:30');
        dashboardAppointment($this->staff, '2027-01-12 23:30', service: 'Domani 00:30');

        $summary = ShopDashboardSummary::for($this->shop, $this->owner);

        expect(todayServices($summary))->toBe([
            'Oggi 00:30', 'Oggi 09:00 completato', 'Oggi 10:00 assente', 'Oggi 15:00 da confermare', 'Oggi 23:30',
        ])
            ->and($summary->day->format('Y-m-d H:i e'))->toBe('2027-01-12 00:00 Europe/Rome');
    });

    it('handles the 23-hour DST day', function () {
        // Sunday 28/03/2027: clocks go from 02:00 CET to 03:00 CEST.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-28 10:00', 'UTC'));

        dashboardAppointment($this->staff, '2027-03-27 22:30', service: 'Sabato 23:30');
        dashboardAppointment($this->staff, '2027-03-27 23:30', service: 'Domenica 00:30');
        dashboardAppointment($this->staff, '2027-03-28 21:30', service: 'Domenica 23:30');
        dashboardAppointment($this->staff, '2027-03-28 22:30', service: 'Lunedì 00:30');

        expect(todayServices(ShopDashboardSummary::for($this->shop, $this->owner)))
            ->toBe(['Domenica 00:30', 'Domenica 23:30']);
    });

    it('limits staff to their own appointments', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12 07:00', 'UTC'));

        dashboardAppointment($this->staff, '2027-01-12 09:00', service: 'Mio');
        dashboardAppointment($this->colleague, '2027-01-12 08:00', service: 'Della collega');
        Appointment::factory()->at('2027-01-12 08:30')->state(['service_name' => 'Altro negozio'])->create();

        $staffSummary = ShopDashboardSummary::for($this->shop, $this->staff);
        $viewer = ShopMember::factory()->for($this->shop)->withPermissions([StaffPermission::ViewAllCalendars])->create();

        expect(todayServices($staffSummary))->toBe(['Mio'])
            ->and($staffSummary->next?->service_name)->toBe('Mio')
            ->and($staffSummary->week['booked'])->toBe(1)
            ->and(todayServices(ShopDashboardSummary::for($this->shop, $viewer)))->toBe(['Della collega', 'Mio'])
            ->and(todayServices(ShopDashboardSummary::for($this->shop, $this->owner)))->toBe(['Della collega', 'Mio']);
    });
});

describe('next appointment', function () {
    it('is the first active appointment not started yet', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12 10:00', 'UTC'));

        dashboardAppointment($this->staff, '2027-01-12 09:30', service: 'Iniziato');
        dashboardAppointment($this->staff, '2027-01-12 11:00', AppointmentStatus::CancelledByShop, 'Annullato');
        dashboardAppointment($this->staff, '2027-01-20 09:00', service: 'Più avanti');
        dashboardAppointment($this->colleague, '2027-01-15 09:00', AppointmentStatus::Pending, 'Prossimo');

        expect(ShopDashboardSummary::for($this->shop, $this->owner)->next?->service_name)->toBe('Prossimo')
            ->and(ShopDashboardSummary::for($this->shop, $this->staff)->next?->service_name)->toBe('Più avanti');
    });

    it('is null when nothing is planned', function () {
        expect(ShopDashboardSummary::for($this->shop, $this->owner)->next)->toBeNull();
    });
});

describe('week counts', function () {
    it('counts Monday to Sunday in shop time', function () {
        // Wednesday 13/01/2027; week = Mon 11/01 … Sun 17/01 (local).
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 12:00', 'UTC'));

        dashboardAppointment($this->staff, '2027-01-10 22:59', service: 'Domenica prima');       // Sun 10 23:59 local
        dashboardAppointment($this->staff, '2027-01-10 23:00');                                  // Mon 11 00:00 local
        dashboardAppointment($this->staff, '2027-01-12 09:00', AppointmentStatus::Pending);
        dashboardAppointment($this->staff, '2027-01-12 10:00', AppointmentStatus::Completed);
        dashboardAppointment($this->staff, '2027-01-13 10:00', AppointmentStatus::CancelledByCustomer);
        dashboardAppointment($this->staff, '2027-01-14 10:00', AppointmentStatus::CancelledByShop);
        dashboardAppointment($this->staff, '2027-01-15 10:00', AppointmentStatus::NoShow);
        dashboardAppointment($this->colleague, '2027-01-17 22:30', AppointmentStatus::Pending); // Sun 17 23:30 local
        dashboardAppointment($this->staff, '2027-01-17 23:00');                                  // Mon 18 00:00 local

        $summary = ShopDashboardSummary::for($this->shop, $this->owner);

        expect($summary->week)->toBe(['booked' => 4, 'pending' => 2, 'cancelled' => 2, 'no_show' => 1])
            ->and($summary->weekStart->format('d/m/Y'))->toBe('11/01/2027')
            ->and($summary->weekEnd->format('d/m/Y'))->toBe('17/01/2027')
            ->and(ShopDashboardSummary::for($this->shop, $this->staff)->week)
            ->toBe(['booked' => 3, 'pending' => 1, 'cancelled' => 2, 'no_show' => 1]);
    });

    it('covers the spring DST week (Mon 22/03 – Sun 28/03/2027)', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-24 12:00', 'UTC'));

        dashboardAppointment($this->staff, '2027-03-21 22:30'); // Sun 21 23:30 CET: previous week
        dashboardAppointment($this->staff, '2027-03-21 23:30'); // Mon 22 00:30 CET
        dashboardAppointment($this->staff, '2027-03-28 21:30'); // Sun 28 23:30 CEST
        dashboardAppointment($this->staff, '2027-03-28 22:30'); // Mon 29 00:30 CEST: next week

        expect(ShopDashboardSummary::for($this->shop, $this->owner)->week['booked'])->toBe(2);
    });

    it('covers the autumn DST week (Mon 19/10 – Sun 25/10/2026)', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-25 12:00', 'UTC'));

        dashboardAppointment($this->staff, '2026-10-18 21:30'); // Sun 18 23:30 CEST: previous week
        dashboardAppointment($this->staff, '2026-10-18 22:30'); // Mon 19 00:30 CEST
        dashboardAppointment($this->staff, '2026-10-25 22:30'); // Sun 25 23:30 CET
        dashboardAppointment($this->staff, '2026-10-25 23:30'); // Mon 26 00:30 CET: next week

        $summary = ShopDashboardSummary::for($this->shop, $this->owner);

        expect($summary->week['booked'])->toBe(2)
            ->and($summary->weekStart->format('d/m/Y'))->toBe('19/10/2026');
    });

    it('returns zeros for an empty week', function () {
        expect(ShopDashboardSummary::for($this->shop, $this->owner)->week)
            ->toBe(['booked' => 0, 'pending' => 0, 'cancelled' => 0, 'no_show' => 0]);
    });
});

describe('page', function () {
    it('renders today, the next appointment and the week counts in shop time', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12 10:00', 'UTC'));

        $customer = Customer::factory()->for($this->shop)->create(['first_name' => 'Mario', 'last_name' => 'Rossi']);
        Appointment::factory()->forMember($this->staff)->forCustomer($customer)->at('2027-01-12 22:30')
            ->state(['service_name' => 'Taglio serale'])->create();

        $this->actingAs($this->owner->user)->get(route('shop.dashboard', ['shop' => $this->shop]))
            ->assertOk()
            ->assertSee(__('shop.dashboard.today.title', ['date' => 'martedì 12 gennaio 2027']))
            ->assertSee('23:30')
            ->assertSee('Mario Rossi')
            ->assertSee(route('shop.customers.show', ['shop' => $this->shop, 'customer' => $customer]), false)
            ->assertSee('Taglio serale')
            ->assertSee(__('shop.dashboard.today.with', ['name' => 'Gino']))
            ->assertSee(__('shop.dashboard.next.at', ['date' => 'martedì 12/01', 'time' => '23:30']))
            ->assertSee(__('shop.dashboard.week.range', ['from' => '11/01/2027', 'to' => '17/01/2027']));
    });

    it('shows a placeholder for deleted customers', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12 07:00', 'UTC'));

        $customer = Customer::factory()->for($this->shop)->create(['first_name' => 'Nascosto']);
        Appointment::factory()->forMember($this->staff)->forCustomer($customer)->at('2027-01-12 09:00')->create();
        $customer->delete();

        $this->actingAs($this->owner->user)->get(route('shop.dashboard', ['shop' => $this->shop]))
            ->assertOk()
            ->assertDontSee('Nascosto')
            ->assertSee(__('shop.dashboard.deleted_customer'));
    });

    it('does not run one query per appointment', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12 07:00', 'UTC'));

        foreach (range(8, 12) as $hour) {
            dashboardAppointment($hour % 2 === 0 ? $this->staff : $this->colleague, sprintf('2027-01-12 %02d:00', $hour));
        }

        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->owner->user)->get(route('shop.dashboard', ['shop' => $this->shop]))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $count(); // warm-up (first request of the test boots caches)
        $withFive = $count();
        dashboardAppointment($this->colleague, '2027-01-12 15:00');
        dashboardAppointment($this->staff, '2027-01-12 16:00', service: 'Altro');

        expect($count())->toBe($withFive);
    });

    it('caps today\'s list and links to the calendar for the rest', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12 06:00', 'UTC'));

        foreach (range(0, ShopDashboardSummary::TODAY_LIMIT + 3) as $i) {
            dashboardAppointment($this->staff, sprintf('2027-01-12 %02d:00', 7 + $i), service: sprintf('Servizio %02d', $i + 1));
        }

        $total = ShopDashboardSummary::TODAY_LIMIT + 4;
        $summary = ShopDashboardSummary::for($this->shop, $this->owner);

        expect($summary->today)->toHaveCount(ShopDashboardSummary::TODAY_LIMIT)
            ->and($summary->todayCount)->toBe($total)
            ->and(todayServices($summary)[0])->toBe('Servizio 01');

        $this->actingAs($this->owner->user)->get(route('shop.dashboard', ['shop' => $this->shop]))
            ->assertOk()
            ->assertSee('Servizio 08')
            ->assertDontSee('Servizio 09')
            ->assertSee(trans_choice('shop.dashboard.today.more', 4, ['count' => 4]))
            ->assertSee(__('shop.dashboard.today.see_all', ['count' => $total]))
            ->assertSee(route('shop.calendar.index', ['shop' => $this->shop, 'data' => '2027-01-12']), false);
    });

    it('does not show the link when every appointment of today fits', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-12 06:00', 'UTC'));
        dashboardAppointment($this->staff, '2027-01-12 09:00');

        $summary = ShopDashboardSummary::for($this->shop, $this->owner);

        expect($summary->todayCount)->toBe(1);
        $this->actingAs($this->owner->user)->get(route('shop.dashboard', ['shop' => $this->shop]))
            ->assertOk()
            ->assertDontSee('data-test="today-more"', false);
    });

    it('links "Nuovo appuntamento" to the calendar when the calendar route exists', function () {
        if (! Route::has('shop.calendar.index')) {
            Route::middleware(['web'])->get('/gestione/{shop}/calendario-test', fn () => 'ok')->name('shop.calendar.index');
            Route::getRoutes()->refreshNameLookups();
        }

        Livewire::actingAs($this->owner->user)->test(Dashboard::class, ['shop' => $this->shop])
            ->assertSee(__('shop.dashboard.new_appointment'))
            ->assertSee(route('shop.calendar.index', ['shop' => $this->shop, 'nuovo' => 1]), false);
    });

    it('keeps the onboarding checklist for owners of unpublished shops', function () {
        $this->actingAs($this->owner->user)->get(route('shop.dashboard', ['shop' => $this->shop]))
            ->assertOk()
            ->assertSee(__('onboarding.checklist.title'))
            ->assertSee(__('shop.dashboard.week.title'));
    });
});
