<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Audit\AuditLogger;
use App\Enums\ShopStatus;
use App\Models\AuditLog;
use App\Models\Shop;

/**
 * Super Admin suspend / reactivate of a shop (audited as `shop.suspended` / `shop.reactivated`).
 *
 * - Suspending keeps `is_published` untouched: a suspended shop is hidden anyway (publiclyVisible
 *   requires `active`) and its members get 403 on /gestione.
 * - Reactivating restores the status the shop had before the suspension, read from the latest
 *   `shop.suspended` audit row (draft stays draft = never published; active stays active). Without
 *   such a row (e.g. seeded data) it falls back to `active` if the shop is published, else `draft`.
 */
final class ShopSuspension
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function suspend(Shop $shop, ?string $reason = null): void
    {
        if ($shop->isSuspended()) {
            return;
        }

        $previous = $shop->status;
        $shop->forceFill(['status' => ShopStatus::Suspended])->save();

        $reason = $reason === null ? null : trim($reason);

        $this->audit->log('shop.suspended', $shop, array_filter([
            'status' => [$previous->value, ShopStatus::Suspended->value],
            'reason' => $reason === '' ? null : $reason,
        ], fn (mixed $value): bool => $value !== null));
    }

    public function reactivate(Shop $shop): void
    {
        if (! $shop->isSuspended()) {
            return;
        }

        $target = $this->statusBeforeSuspension($shop);
        $shop->forceFill(['status' => $target])->save();

        $this->audit->log('shop.reactivated', $shop, [
            'status' => [ShopStatus::Suspended->value, $target->value],
        ]);
    }

    public function statusBeforeSuspension(Shop $shop): ShopStatus
    {
        $log = AuditLog::query()
            ->where('action', 'shop.suspended')
            ->where('subject_type', $shop->getMorphClass())
            ->where('subject_id', $shop->getKey())
            ->latest('id')
            ->first();

        $previous = $log?->changes['status'][0] ?? null;
        $status = is_string($previous) ? ShopStatus::tryFrom($previous) : null;

        if ($status !== null && $status !== ShopStatus::Suspended) {
            return $status;
        }

        return $shop->is_published ? ShopStatus::Active : ShopStatus::Draft;
    }
}
