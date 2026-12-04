<?php

declare(strict_types=1);

namespace App\Domain\Features;

use App\Models\Shop;

/**
 * Feature gating hook (docs/02-ARCHITECTURE.md §8). In the MVP every shop is on the `free` plan and
 * paid features are off, except inventory: it is a paid feature but ON by default until plans exist
 * (Decisions log 2026-12-04), so plan gating only has to flip the matrix below. Later this is backed by
 * plans/subscriptions keyed on `shops.plan_code`. A shop on an unknown plan has every feature off.
 *
 * Inventory gating: routes use the `shop.feature:inventory` middleware (404 when off), the inventory
 * policies deny every ability and the navigation hides the entry.
 *
 * Usage: `Features::for($shop)->enabled(Features::SMS)`.
 */
final readonly class Features
{
    public const string SMS = 'sms';

    public const string WHATSAPP = 'whatsapp';

    public const string PUSH_NOTIFICATIONS = 'push_notifications';

    public const string ONLINE_PAYMENTS = 'online_payments';

    public const string DEPOSITS = 'deposits';

    public const string WAITING_LIST = 'waiting_list';

    public const string MULTIPLE_LOCATIONS = 'multiple_locations';

    public const string CUSTOM_DOMAIN = 'custom_domain';

    public const string INVENTORY = 'inventory';

    public const string ADVANCED_REPORTS = 'advanced_reports';

    /**
     * Hard-coded MVP matrix: plan_code => feature => enabled. Unknown plans/features are disabled.
     *
     * @var array<string, array<string, bool>>
     */
    private const array PLANS = [
        'free' => [
            self::SMS => false,
            self::WHATSAPP => false,
            self::PUSH_NOTIFICATIONS => false,
            self::ONLINE_PAYMENTS => false,
            self::DEPOSITS => false,
            self::WAITING_LIST => false,
            self::MULTIPLE_LOCATIONS => false,
            self::CUSTOM_DOMAIN => false,
            // Paid later; on by default until plans exist (roadmap "Later" 2 and 7).
            self::INVENTORY => true,
            self::ADVANCED_REPORTS => false,
        ],
    ];

    private function __construct(private string $planCode) {}

    public static function for(Shop $shop): self
    {
        return new self($shop->plan_code);
    }

    public function enabled(string $feature): bool
    {
        return self::PLANS[$this->planCode][$feature] ?? false;
    }

    public function disabled(string $feature): bool
    {
        return ! $this->enabled($feature);
    }
}
