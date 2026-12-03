<?php

declare(strict_types=1);

namespace App\Actions\Hours;

use App\Enums\ClosureSource;
use App\Models\Closure;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Adds a whole-day closure: shop-local dates "Y-m-d", both inclusive. Holiday closures are
 * idempotent (same shop + source=holiday + start date returns the existing row).
 * Authorisation is the caller's job (ClosurePolicy::create).
 */
final class CreateClosure
{
    public function handle(Shop $shop, string $startsOn, string $endsOn, ?string $reason = null, ClosureSource $source = ClosureSource::Manual): Closure
    {
        $start = self::date($startsOn);
        $end = self::date($endsOn);

        if ($end < $start) {
            throw new InvalidArgumentException("Closure end [{$endsOn}] is before its start [{$startsOn}].");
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
