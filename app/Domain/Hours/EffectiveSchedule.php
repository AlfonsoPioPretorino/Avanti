<?php

declare(strict_types=1);

namespace App\Domain\Hours;

use App\Models\Shop;
use App\Models\ShopMember;

/**
 * Which weekly schedule a shop member works (docs/03-DATA-MODEL.md, working_hours):
 *
 * **Inheritance rule:** a member with NO working hours rows at all inherits the shop opening hours.
 * As soon as at least one row exists, only the member's own rows count (a day without rows is then a
 * day off, even if the shop is open). There is no per-day inheritance.
 *
 * **Outside opening hours:** working hours may extend beyond the opening hours (the editor only warns).
 * The booking engine (docs/04-BOOKING-ENGINE.md §2.3) still intersects with the opening hours for
 * online bookings; the shop can book outside them manually with an explicit override.
 */
final class EffectiveSchedule
{
    private function __construct() {}

    /** Pure form of the rule, for callers that already loaded both schedules (e.g. the slot engine). */
    public static function resolve(WeeklySchedule $workingHours, WeeklySchedule $openingHours): WeeklySchedule
    {
        return $workingHours->isEmpty() ? $openingHours : $workingHours;
    }

    public static function forMember(ShopMember $member, ?Shop $shop = null): WeeklySchedule
    {
        $shop ??= Shop::query()->findOrFail($member->shop_id);

        return self::resolve(
            WeeklySchedule::fromRows($member->workingHours()->where('shop_id', $member->shop_id)->get()),
            self::forShop($shop),
        );
    }

    public static function forShop(Shop $shop): WeeklySchedule
    {
        return WeeklySchedule::fromRows($shop->openingHours()->get());
    }

    public static function inheritsShopHours(ShopMember $member): bool
    {
        return ! $member->workingHours()->where('shop_id', $member->shop_id)->exists();
    }
}
