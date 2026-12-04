<?php

declare(strict_types=1);

namespace App\Actions\Hours;

use App\Domain\Hours\TimeRange;
use App\Enums\ClosureSource;
use App\Models\Closure;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Adds a closure: shop-local dates "Y-m-d", both inclusive; optionally only from $fromTime to $toTime
 * ("H:i", shop-local, half-open, start < end) on each of those days. Holiday closures are always whole
 * days and idempotent (same shop + source=holiday + start date returns the existing row).
 * Authorisation is the caller's job (ClosurePolicy::create).
 */
final class CreateClosure
{
    public function handle(
        Shop $shop,
        string $startsOn,
        string $endsOn,
        ?string $reason = null,
        ClosureSource $source = ClosureSource::Manual,
        ?string $fromTime = null,
        ?string $toTime = null,
    ): Closure {
        $start = self::date($startsOn);
        $end = self::date($endsOn);

        if ($end < $start) {
            throw new InvalidArgumentException("Closure end [{$endsOn}] is before its start [{$startsOn}].");
        }

        $range = null;
        if ($fromTime !== null || $toTime !== null) {
            if ($fromTime === null || $toTime === null || $source === ClosureSource::Holiday) {
                throw new InvalidArgumentException('A closure time range needs both ends (and is not for holidays).');
            }

            // InvalidSchedule (an InvalidArgumentException) on a bad format or an end not after the start.
            $range = TimeRange::fromStrings($fromTime, $toTime);
        }

        if ($source === ClosureSource::Holiday) {
            $existing = $shop->closures()
                ->where('source', ClosureSource::Holiday->value)
                ->whereDate('starts_on', $start)
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $closure = new Closure([
            'starts_on' => $start,
            'ends_on' => $end,
            'from_time' => $range === null ? null : $range->start().':00',
            'to_time' => $range === null ? null : $range->end().':00',
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'source' => $source,
        ]);
        $closure->shop_id = $shop->id;
        $closure->save();

        return $closure;
    }

    private static function date(string $value): string
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException("Invalid date [{$value}].");
        }

        return $value;
    }
}
