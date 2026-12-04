<?php

declare(strict_types=1);

namespace App\Actions\Scheduler;

use App\Domain\Inventory\LowStock;
use App\Domain\Notifications\NotificationRecipients;
use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Notifications\LowStockDigest;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * `avanti:low-stock-digest` (daily, 08:00 Europe/Rome): e-mails the owners of every active shop with
 * the inventory feature the products at or below their low-stock threshold. Shops with nothing low
 * (or without the feature, or without a reachable owner) get nothing. It repeats every day while a
 * product stays low: the owner fixes it by loading stock or changing the threshold.
 */
final class SendLowStockDigests
{
    public const int LISTED_PRODUCTS = 20;

    /** @return int Number of shops notified. */
    public function handle(): int
    {
        $notified = 0;

        foreach (Shop::query()->where('status', ShopStatus::Active->value)->lazyById(100) as $shop) {
            try {
                $lowStock = LowStock::for($shop, self::LISTED_PRODUCTS);

                if ($lowStock->isEmpty()) {
                    continue;
                }

                $owners = NotificationRecipients::owners($shop->id);

                if ($owners->isEmpty()) {
                    continue;
                }

                Notification::send($owners, new LowStockDigest($shop, $lowStock->count, $lowStock->products));
                $notified++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $notified;
    }
}
