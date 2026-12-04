<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Models\Shop;
use Illuminate\Support\Facades\DB;

/**
 * Cheap fingerprint of what the shop calendar shows, polled by the open calendar (live updates without
 * websockets: the VPS has no Node/Redis). When it changes the browser refetches the events.
 *
 * - `version`: count + latest change of appointments, time off and closures (one query each, on
 *   indexed shop_id). Any booking, answer, move, cancellation or absence changes it.
 * - `latestId`: highest appointment id, so the browser can tell "a new booking arrived" from other edits.
 *
 * `$memberId` scopes appointments and time off to one member (staff who only see their own calendar),
 * so they never learn about colleagues' changes.
 */
final class CalendarVersion
{
    /**
     * @return array{version: string, latestId: int}
     */
    public function for(Shop $shop, ?int $memberId): array
    {
        $appointments = DB::table('appointments')
            ->where('shop_id', $shop->id)
            ->when($memberId !== null, fn ($q) => $q->where('shop_member_id', $memberId))
            ->selectRaw('count(*) as total, max(updated_at) as changed, max(id) as latest')
            ->first();

        $timeOff = DB::table('time_offs')
            ->where('shop_id', $shop->id)
            ->when($memberId !== null, fn ($q) => $q->where('shop_member_id', $memberId))
            ->selectRaw('count(*) as total, max(updated_at) as changed')
            ->first();

        $closures = DB::table('closures')
            ->where('shop_id', $shop->id)
            ->selectRaw('count(*) as total, max(updated_at) as changed')
            ->first();

        $parts = [];
        foreach ([$appointments, $timeOff, $closures] as $row) {
            $parts[] = ($row->total ?? 0).'@'.($row->changed ?? '');
        }

        return [
            'version' => hash('xxh128', implode('|', $parts)),
            'latestId' => (int) ($appointments->latest ?? 0),
        ];
    }
}
