<?php

declare(strict_types=1);

namespace App\Actions\Scheduler;

use App\Domain\Hours\HolidaySuggestions;
use App\Domain\Notifications\NotificationRecipients;
use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Notifications\HolidayClosuresReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * `avanti:holiday-reminders` (yearly, 1 December): e-mails the owners of every active shop the
 * Italian public holidays of next year (shop-local year) not yet accepted as closures. Shops with
 * nothing left to suggest, or without a reachable owner, are skipped.
 */
final class SendHolidayReminders
{
    /** @return int Number of shops notified. */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $notified = 0;

        foreach (Shop::query()->where('status', ShopStatus::Active->value)->lazyById(100) as $shop) {
            try {
                $year = (int) $now->setTimezone($shop->timezone)->format('Y') + 1;
                $holidays = array_values(array_filter(
                    HolidaySuggestions::forShop($shop, $now),
                    fn (array $holiday): bool => $holiday['date']->year === $year,
                ));

                $owners = $holidays === [] ? collect() : NotificationRecipients::owners($shop->id);

                if ($owners->isEmpty()) {
                    continue;
                }

                Notification::send($owners, new HolidayClosuresReminder($shop, $year, array_map(
                    fn (array $holiday): array => ['date' => $holiday['date'], 'key' => $holiday['key'], 'name' => $holiday['name']],
                    $holidays,
                )));
                $notified++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $notified;
    }
}
