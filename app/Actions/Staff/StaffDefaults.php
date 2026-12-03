<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\Shop;

final class StaffDefaults
{
    /** Calendar colours offered to staff (all readable with white text). */
    public const array CALENDAR_COLORS = ['#C2372E', '#2F6FDE', '#2E9E6B', '#8E44AD', '#B45309', '#0E7490', '#BE185D', '#4D7C0F'];

    /**
     * First palette colour not yet used by the shop's members (cycles when all are taken).
     */
    public static function nextCalendarColor(Shop $shop): string
    {
        $used = $shop->members()->pluck('calendar_color')->map(fn (mixed $c): string => strtoupper((string) $c))->all();

        foreach (self::CALENDAR_COLORS as $color) {
            if (! in_array($color, $used, true)) {
                return $color;
            }
        }

        return self::CALENDAR_COLORS[count($used) % count(self::CALENDAR_COLORS)];
    }

    public static function nextSortOrder(Shop $shop): int
    {
        return ((int) $shop->members()->max('sort_order')) + 1;
    }
}
