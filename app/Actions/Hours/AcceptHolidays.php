<?php

declare(strict_types=1);

namespace App\Actions\Hours;

use App\Domain\Hours\HolidaySuggestions;
use App\Enums\ClosureSource;
use App\Models\Closure;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Turns holiday suggestions into closures (source=holiday, reason = holiday name). Suggestion ids
 * come from the client, so each one is re-derived from ItalianHolidays: unknown ids are refused.
 * Already accepted holidays are skipped (no duplicates).
 */
final class AcceptHolidays
{
    public function __construct(private readonly CreateClosure $createClosure) {}

    /**
     * @param  list<string>  $ids  suggestion ids ("Y-m-d:key", see HolidaySuggestions::id())
     * @return list<Closure>
     */
    public function handle(Shop $shop, array $ids): array
    {
        $holidays = [];

        foreach ($ids as $id) {
            $holiday = HolidaySuggestions::find($id);

            if ($holiday === null) {
                throw new InvalidArgumentException("Unknown holiday suggestion [{$id}].");
            }

            $holidays[] = $holiday;
        }

        return DB::transaction(fn (): array => array_map(
            fn (array $holiday): Closure => $this->createClosure->handle(
                $shop,
                $holiday['date']->toDateString(),
                $holiday['date']->toDateString(),
                $holiday['name'],
                ClosureSource::Holiday,
            ),
            $holidays,
        ));
    }
}
