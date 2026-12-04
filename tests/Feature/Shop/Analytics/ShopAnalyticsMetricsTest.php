<?php

declare(strict_types=1);

use App\Domain\Analytics\AnalyticsPeriod;
use App\Domain\Analytics\ShopAnalytics;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/*
| Every metric of ShopAnalytics against a small, hand-computed data set.
|
| "Now" = Thursday 15/04/2027 10:00 UTC. Period = March 2027 (local): [28/02 23:00 UTC, 31/03 22:00 UTC),
| across the spring-forward change of Sunday 28/03 (CET +1 → CEST +2).
|
| In the period (local times):
|   Carla  completed Tue 02/03 09:00 Anna  Taglio 30,00   (returning: visited 10/02)
|   Carla  completed Tue 16/03 09:00 Anna  Taglio 30,00
|   Carla  completed Tue 30/03 09:00 Bruno Taglio 30,00   (CEST)
|   Carla  confirmed Thu 25/03 never marked              → ignored
|   Dario  completed Fri 05/03 15:00 Bruno Colore 50,00   (new)
|   Dario  no-show   Fri 12/03 15:00 Bruno
|   Elena  completed Sat 20/03 10:00 Anna  Consulenza "price on request" (new)
|   Elena  cancelled Sun 21/03                            → ignored
|   Gina   completed Wed 10/03 11:00 Anna  Taglio 20,00   (new, customer soft-deleted later)
|   Hugo   completed Mon 01/03 00:30 Anna  Taglio 10,00   (new; 28/02 23:30 UTC)
| Outside: Ivo completed Thu 01/04 00:30 (31/03 22:30 UTC); shop B's visit of € 999,99 in March.
*/

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-04-15 10:00', 'UTC'));

    $shop = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $this->shop = $shop;
    $this->anna = ShopMember::factory()->for($shop)->owner()->create(['display_name' => 'Anna']);
    $this->bruno = ShopMember::factory()->for($shop)->staff()->create(['display_name' => 'Bruno']);

    $taglio = Service::factory()->for($shop)->create(['name' => 'Taglio', 'price_cents' => 3000]);
    $colore = Service::factory()->for($shop)->create(['name' => 'Colore', 'price_cents' => 5000]);
    $consulenza = Service::factory()->for($shop)->priceOnRequest()->create(['name' => 'Consulenza']);

    $people = [];
    foreach (['Carla', 'Dario', 'Elena', 'Fabio', 'Gina', 'Hugo', 'Ivo', 'Lara', 'Mario', 'Nina'] as $name) {
        $people[$name] = Customer::factory()->for($shop)->create(['first_name' => $name, 'last_name' => 'Rossi']);
    }
    $this->people = $people;

    $visit = function (string $who, string $utc, ShopMember $member, Service $service, ?int $price, AppointmentStatus $status = AppointmentStatus::Completed) use ($people): Appointment {
        return Appointment::factory()
            ->forCustomer($people[$who])->forMember($member)->forService($service)->at($utc)->status($status)
            ->state(['price_cents' => $price])
            ->create();
    };

    // Before the period.
    $visit('Carla', '2027-02-10 09:00', $this->anna, $taglio, 3000);
    $visit('Fabio', '2026-12-01 10:00', $this->anna, $taglio, 2000);
    $visit('Lara', '2027-01-10 10:00', $this->anna, $colore, 4000);
    $visit('Lara', '2027-04-20 10:00', $this->anna, $taglio, 3000, AppointmentStatus::Confirmed); // upcoming
    $visit('Mario', '2027-01-05 10:00', $this->bruno, $taglio, 1500);
    $visit('Mario', '2027-01-20 10:00', $this->bruno, $taglio, 1500);
    $visit('Mario', '2027-04-22 10:00', $this->bruno, $taglio, 1500, AppointmentStatus::CancelledByCustomer); // not upcoming
    $visit('Nina', '2026-11-01 10:00', $this->anna, $taglio, 9000);

    // In the period.
    $visit('Carla', '2027-03-02 08:00', $this->anna, $taglio, 3000);
    $visit('Carla', '2027-03-16 08:00', $this->anna, $taglio, 3000);
    $visit('Carla', '2027-03-30 07:00', $this->bruno, $taglio, 3000);
    $visit('Carla', '2027-03-25 08:00', $this->anna, $taglio, 3000, AppointmentStatus::Confirmed);
    $visit('Dario', '2027-03-05 14:00', $this->bruno, $colore, 5000);
    $visit('Dario', '2027-03-12 14:00', $this->bruno, $colore, 5000, AppointmentStatus::NoShow);
    $visit('Elena', '2027-03-20 09:00', $this->anna, $consulenza, null);
    $visit('Elena', '2027-03-21 09:00', $this->anna, $consulenza, null, AppointmentStatus::CancelledByCustomer);
    $visit('Gina', '2027-03-10 10:00', $this->anna, $taglio, 2000);
    $visit('Hugo', '2027-02-28 23:30', $this->anna, $taglio, 1000);

    // After the period.
    $visit('Ivo', '2027-03-31 22:30', $this->anna, $taglio, 1000);

    $people['Gina']->delete();
    $people['Nina']->delete();

    // Another shop: must never show up.
    $other = Shop::factory()->active()->create(['timezone' => 'Europe/Rome']);
    $this->otherMember = ShopMember::factory()->for($other)->owner()->create();
    $otherCustomer = Customer::factory()->for($other)->create(['first_name' => 'Zeno']);
    Appointment::factory()->forCustomer($otherCustomer)->forMember($this->otherMember)->at('2027-03-10 10:00')
        ->status(AppointmentStatus::Completed)->state(['price_cents' => 99999])->create();
    Appointment::factory()->forCustomer($otherCustomer)->forMember($this->otherMember)->at('2027-03-11 10:00')
        ->status(AppointmentStatus::NoShow)->create();
    Appointment::factory()->forCustomer(Customer::factory()->for($other)->create(['first_name' => 'Olga']))->forMember($this->otherMember)
        ->at('2026-10-01 10:00')->status(AppointmentStatus::Completed)->create();

    $this->march = AnalyticsPeriod::custom('2027-03-01', '2027-03-31', 'Europe/Rome');
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  list<array{name: string}>  $rows
 * @return list<string>
 */
function analyticsNames(array $rows): array
{
    return array_map(fn (array $row): string => $row['name'], $rows);
}

it('computes the summary of the period', function () {
    $summary = (new ShopAnalytics($this->shop, $this->march))->summary();

    expect($summary)->toBe([
        'visits' => 7,                          // Carla ×3, Dario, Elena, Gina, Hugo
        'revenue_cents' => 17000,               // 3 × 30 + 50 + 20 + 10 (Elena: price on request)
        'priced_visits' => 6,
        'customers' => 5,
        'new_customers' => 4,                   // Dario, Elena, Gina, Hugo; Carla came in February
        'returning_customers' => 1,
        'no_shows' => 1,
        'no_show_rate' => 0.125,                // 1 / (7 + 1)
        'average_ticket_cents' => 2833,         // 170,00 / 6 = 28,333…
        'visits_per_customer' => 1.4,           // 7 / 5
        'average_interval_days' => 14.0,        // Carla: 02/03 08:00 → 30/03 07:00 UTC = 27 d 23 h, / 2 = 13.98
    ]);
});

it('restricts the period metrics to one member, "new" still meaning new to the shop', function () {
    $summary = (new ShopAnalytics($this->shop, $this->march, $this->bruno->id))->summary();

    expect($summary)->toMatchArray([
        'visits' => 2,              // Carla 30/03, Dario 05/03
        'revenue_cents' => 8000,
        'customers' => 2,
        'new_customers' => 1,       // Dario
        'returning_customers' => 1, // Carla
        'no_shows' => 1,
        'no_show_rate' => 1 / 3,
        'average_interval_days' => null,
    ]);
});

it('ranks the most frequent and the most valuable customers', function () {
    $analytics = new ShopAnalytics($this->shop, $this->march);
    $byVisits = $analytics->topCustomers('visits');
    $byValue = $analytics->topCustomers('revenue');

    expect(analyticsNames($byVisits))->toBe(['Carla Rossi', 'Dario Rossi', 'Gina Rossi', 'Hugo Rossi', 'Elena Rossi'])
        ->and($byVisits[0])->toMatchArray([
            'ulid' => $this->people['Carla']->ulid, 'visits' => 3, 'revenue_cents' => 9000, 'deleted' => false,
            'last_visit_at' => '2027-03-30 07:00:00',
        ])
        ->and($byVisits[2]['deleted'])->toBeTrue()
        ->and(analyticsNames($byValue))->toBe(['Carla Rossi', 'Dario Rossi', 'Gina Rossi', 'Hugo Rossi', 'Elena Rossi'])
        ->and(array_column($byValue, 'revenue_cents'))->toBe([9000, 5000, 2000, 1000, 0]);
});

it('ranks by value before visits when they disagree', function () {
    // A single € 200 visit for Elena in the period: first by value, still behind Carla by visits.
    Appointment::factory()->forCustomer($this->people['Elena'])->forMember($this->anna)->at('2027-03-15 09:00')
        ->status(AppointmentStatus::Completed)->state(['price_cents' => 20000])->create();

    $analytics = new ShopAnalytics($this->shop, $this->march);

    expect(analyticsNames($analytics->topCustomers('revenue'))[0])->toBe('Elena Rossi')
        ->and(analyticsNames($analytics->topCustomers('visits'))[0])->toBe('Carla Rossi');
});

it('counts visits by local weekday and hour, across the DST change', function () {
    $busiest = (new ShopAnalytics($this->shop, $this->march))->busiest();

    // Tuesday 09:00 three times (CET twice, CEST once); Hugo on Monday 00:30; no-shows not counted.
    expect($busiest['weekdays'])->toBe([1 => 1, 2 => 3, 3 => 1, 4 => 0, 5 => 1, 6 => 1, 7 => 0])
        ->and(array_filter($busiest['hours']))->toBe([0 => 1, 9 => 3, 10 => 1, 11 => 1, 15 => 1]);
});

it('ranks the services of the period', function () {
    expect((new ShopAnalytics($this->shop, $this->march))->services())->toBe([
        ['name' => 'Taglio', 'visits' => 5, 'revenue_cents' => 12000],
        ['name' => 'Colore', 'visits' => 1, 'revenue_cents' => 5000],
        ['name' => 'Consulenza', 'visits' => 1, 'revenue_cents' => 0],
    ]);
});

it('lists customers not seen for more than N days without an upcoming appointment', function () {
    // 60 days before now = 14/02/2027 10:00 UTC. Lara has an upcoming appointment, Nina is deleted.
    $lapsed = (new ShopAnalytics($this->shop, $this->march))->lapsed();

    expect($lapsed['threshold_days'])->toBe(60)
        ->and($lapsed['total'])->toBe(2)
        ->and(analyticsNames($lapsed['customers']))->toBe(['Mario Rossi', 'Fabio Rossi'])
        ->and($lapsed['customers'][0])->toMatchArray(['visits' => 2, 'revenue_cents' => 3000, 'last_visit_at' => '2027-01-20 10:00:00']);

    // 30 days = 16/03/2027 10:00 UTC: Dario (05/03) and Hugo (01/03) join; Carla, Elena and Ivo came later.
    $lapsed30 = (new ShopAnalytics($this->shop, $this->march, null, 30))->lapsed();

    expect(analyticsNames($lapsed30['customers']))->toBe(['Dario Rossi', 'Mario Rossi', 'Fabio Rossi', 'Hugo Rossi'])
        ->and($lapsed30['total'])->toBe(4);
});

it('ignores the member filter and the period for lapsed customers', function () {
    $lapsed = (new ShopAnalytics($this->shop, AnalyticsPeriod::preset('30', 'Europe/Rome'), $this->anna->id))->lapsed();

    expect(analyticsNames($lapsed['customers']))->toBe(['Mario Rossi', 'Fabio Rossi']);
});

it('never mixes in another shop, even with that shop\'s member id', function () {
    $mine = (new ShopAnalytics($this->shop, $this->march))->compute();
    $foreignMember = (new ShopAnalytics($this->shop, $this->march, $this->otherMember->id))->compute();

    $names = collect([...$mine['top_by_visits'], ...$mine['top_by_value'], ...$mine['lapsed']['customers']])->pluck('name');

    expect($names)->not->toContain('Zeno')
        ->and($names)->not->toContain('Olga')
        ->and($mine['summary']['revenue_cents'])->toBe(17000)
        ->and($mine['summary']['no_shows'])->toBe(1)
        ->and($foreignMember['summary']['visits'])->toBe(0)
        ->and($foreignMember['summary']['no_shows'])->toBe(0)
        ->and($foreignMember['top_by_visits'])->toBe([])
        ->and($foreignMember['services'])->toBe([]);
});

it('returns empty metrics for a period without appointments', function () {
    $report = (new ShopAnalytics($this->shop, AnalyticsPeriod::custom('2025-01-01', '2025-01-31', 'Europe/Rome')))->report();

    expect($report->isEmpty())->toBeTrue()
        ->and($report->summary)->toMatchArray([
            'visits' => 0, 'revenue_cents' => 0, 'customers' => 0, 'new_customers' => 0, 'no_show_rate' => null,
            'average_ticket_cents' => null, 'visits_per_customer' => null, 'average_interval_days' => null,
        ])
        ->and($report->topByVisits)->toBe([])
        ->and($report->services)->toBe([])
        ->and($report->activeHours())->toBe([])
        ->and($report->lapsedTotal)->toBe(2);
});

it('caches the report per shop, period, member and threshold', function () {
    $first = (new ShopAnalytics($this->shop, $this->march))->report();

    Appointment::factory()->forCustomer($this->people['Elena'])->forMember($this->anna)->at('2027-03-15 09:00')
        ->status(AppointmentStatus::Completed)->state(['price_cents' => 20000])->create();

    $cached = (new ShopAnalytics($this->shop, $this->march))->report();
    $otherMember = (new ShopAnalytics($this->shop, $this->march, $this->anna->id))->report();

    expect($cached->summary['visits'])->toBe($first->summary['visits'])
        ->and($otherMember->summary['visits'])->toBe(6); // fresh: 5 of Anna's before + the new one

    Cache::flush();

    expect((new ShopAnalytics($this->shop, $this->march))->report()->summary['visits'])->toBe(8);
});

it('hydrates the cached report with instants and the active hours', function () {
    $report = (new ShopAnalytics($this->shop, $this->march))->report();

    expect($report->topByVisits[0]['last_visit_at'])->toBeInstanceOf(CarbonImmutable::class)
        ->and($report->topByVisits[0]['last_visit_at']->format('Y-m-d H:i e'))->toBe('2027-03-30 07:00 UTC')
        ->and(array_keys($report->activeHours()))->toBe(range(0, 15))
        ->and($report->isEmpty())->toBeFalse();
});
