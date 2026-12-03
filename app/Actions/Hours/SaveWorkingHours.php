<?php

declare(strict_types=1);

namespace App\Actions\Hours;

use App\Domain\Hours\WeeklySchedule;
use App\Models\ShopMember;
use App\Models\WorkingHour;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Replaces the working hours of a member. `null` = "use the shop opening hours" (all rows deleted,
 * see App\Domain\Hours\EffectiveSchedule). An empty custom schedule is refused: with no rows the
 * member would silently inherit the shop hours instead of "never working" (deactivate the member,
 * or mark them as not bookable, for that).
 *
 * Authorisation is the caller's job (WorkingHourPolicy::manage).
 */
final class SaveWorkingHours
{
    public function handle(ShopMember $member, ?WeeklySchedule $schedule): void
    {
        if ($schedule !== null && $schedule->isEmpty()) {
            throw new InvalidArgumentException('A custom working schedule needs at least one range; pass null to use the shop hours.');
        }

        DB::transaction(function () use ($member, $schedule): void {
            // Same lock as bookings (docs/04-BOOKING-ENGINE.md §4): the member row.
            ShopMember::query()->withoutGlobalScopes()->whereKey($member->getKey())->lockForUpdate()->first();

            $member->workingHours()->delete();

            foreach ($schedule?->toRows() ?? [] as $row) {
                $hour = new WorkingHour([
                    'day_of_week' => $row['day_of_week'],
                    'starts_at' => $row['start'],
                    'ends_at' => $row['end'],
                ]);
                $hour->shop_id = $member->shop_id;
                $hour->shop_member_id = $member->id;
                $hour->save();
            }
        });
    }
}
