<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use Carbon\CarbonImmutable;

/**
 * Read model of the statistics page, rebuilt from the cached arrays of ShopAnalytics::compute().
 * Customer rows carry the customer's ulid (link to the customer page), name, visits, value in cents
 * and the last visit as a UTC instant.
 *
 * @phpstan-type CustomerRow array{ulid: string, name: string, deleted: bool, visits: int, revenue_cents: int, last_visit_at: CarbonImmutable}
 * @phpstan-type Summary array{visits: int, revenue_cents: int, priced_visits: int, customers: int, new_customers: int,
 *     returning_customers: int, no_shows: int, no_show_rate: float|null, average_ticket_cents: int|null,
 *     visits_per_customer: float|null, average_interval_days: float|null}
 */
final readonly class AnalyticsReport
{
    /**
     * @param  Summary  $summary
     * @param  list<CustomerRow>  $topByVisits
     * @param  list<CustomerRow>  $topByValue
     * @param  array<int, int>  $weekdays  ISO weekday (1 = Monday) => visits
     * @param  array<int, int>  $hours  local hour 0–23 => visits
     * @param  list<array{name: string, visits: int, revenue_cents: int}>  $services
     * @param  list<CustomerRow>  $lapsed
     */
    public function __construct(
        public array $summary,
        public array $topByVisits,
        public array $topByValue,
        public array $weekdays,
        public array $hours,
        public array $services,
        public int $lapsedThresholdDays,
        public int $lapsedTotal,
        public array $lapsed,
    ) {}

    /**
     * @param  array<string, mixed>  $data  output of ShopAnalytics::compute()
     */
    public static function fromArray(array $data): self
    {
        /** @var array{summary: Summary, top_by_visits: list<array<string, mixed>>, top_by_value: list<array<string, mixed>>, busiest: array{weekdays: array<int, int>, hours: array<int, int>}, services: list<array{name: string, visits: int, revenue_cents: int}>, lapsed: array{threshold_days: int, total: int, customers: list<array<string, mixed>>}} $data */
        return new self(
            summary: $data['summary'],
            topByVisits: self::customers($data['top_by_visits']),
            topByValue: self::customers($data['top_by_value']),
            weekdays: $data['busiest']['weekdays'],
            hours: $data['busiest']['hours'],
            services: $data['services'],
            lapsedThresholdDays: $data['lapsed']['threshold_days'],
            lapsedTotal: $data['lapsed']['total'],
            lapsed: self::customers($data['lapsed']['customers']),
        );
    }

    /** Nothing happened in the period (no visit and no no-show). */
    public function isEmpty(): bool
    {
        return $this->summary['visits'] === 0 && $this->summary['no_shows'] === 0;
    }

    /**
     * Local hours from the first to the last one with visits (an empty list when there are none), so the
     * chart shows the working day without the empty night hours.
     *
     * @return array<int, int>
     */
    public function activeHours(): array
    {
        $busy = array_keys(array_filter($this->hours, fn (int $visits): bool => $visits > 0));

        if ($busy === []) {
            return [];
        }

        return array_slice($this->hours, min($busy), max($busy) - min($busy) + 1, true);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<CustomerRow>
     */
    private static function customers(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'ulid' => (string) $row['ulid'],
            'name' => (string) $row['name'],
            'deleted' => (bool) $row['deleted'],
            'visits' => (int) $row['visits'],
            'revenue_cents' => (int) $row['revenue_cents'],
            'last_visit_at' => CarbonImmutable::parse((string) $row['last_visit_at'], 'UTC'),
        ], $rows);
    }
}
