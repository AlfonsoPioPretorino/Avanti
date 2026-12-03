<?php

declare(strict_types=1);

namespace App\Actions\Hours;

use App\Domain\Hours\WeeklySchedule;
use App\Models\OpeningHour;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the whole week of opening hours of a shop (an empty schedule = closed every day).
 * Authorisation is the caller's job (ShopPolicy::update).
 */
final class SaveOpeningHours
{
    public function handle(Shop $shop, WeeklySchedule $schedule): void
    {
        DB::transaction(function () use ($shop, $schedule): void {
            // Serialise concurrent saves of the same shop so the week is never a mix of two edits.
            Shop::query()->whereKey($shop->getKey())->lockForUpdate()->first();

            $shop->openingHours()->delete();

            foreach ($schedule->toRows() as $row) {
                $hour = new OpeningHour([
                    'day_of_week' => $row['day_of_week'],
                    'opens_at' => $row['start'],
                    'closes_at' => $row['end'],
                ]);
                $hour->shop_id = $shop->id;
                $hour->save();
            }
        });
    }
}
