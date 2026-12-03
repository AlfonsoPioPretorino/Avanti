<?php

declare(strict_types=1);

namespace App\Domain\Hours;

use App\Enums\ClosureSource;
use App\Models\Shop;
use App\Support\ItalianHolidays;
use Carbon\CarbonImmutable;

/**
 * Italian holidays offered to a shop as closures: current and next year, from today (shop-local)
 * on, minus those already accepted (a closure with source=holiday starting on that date).
 */
final class HolidaySuggestions
{
    private function __construct() {}

    /**
     * @return list<array{id: string, date: CarbonImmutable, key: string, name: string}>
     */
    public static function forShop(Shop $shop, ?CarbonImmutable $now = null): array
    {
        $today = ($now ?? CarbonImmutable::now())->setTimezone($shop->timezone)->toDateString();
        $year = (int) substr($today, 0, 4);

        $accepted = $shop->closures()
            ->where('source', ClosureSource::Holiday->value)
            ->whereDate('starts_on', '>=', $today)
            ->get()
            ->map(fn ($closure): string => $closure->starts_on->toDateString())
            ->all();

        $suggestions = [];

        foreach ([$year, $year + 1] as $y) {
            foreach (ItalianHolidays::forYear($y) as $holiday) {
                $date = $holiday['date']->toDateString();

                if ($date < $today || in_array($date, $accepted, true)) {
                    continue;
                }

                $suggestions[] = ['id' => self::id($holiday['date'], $holiday['key'])] + $holiday;
            }
        }

        return $suggestions;
    }

    public static function id(CarbonImmutable $date, string $key): string
    {
        return $date->toDateString().':'.$key;
    }

    /**
     * Re-derives a holiday from its suggestion id; null when the id is not a real holiday.
     *
     * @return array{date: CarbonImmutable, key: string, name: string}|null
     */
    public static function find(string $id): ?array
    {
        if (preg_match('/^(\d{4})-\d{2}-\d{2}:[a-z_]+$/', $id, $m) !== 1 || (int) $m[1] < 1583) {
            return null;
        }

        foreach (ItalianHolidays::forYear((int) $m[1]) as $holiday) {
            if (self::id($holiday['date'], $holiday['key']) === $id) {
                return $holiday;
            }
        }

        return null;
    }
}
