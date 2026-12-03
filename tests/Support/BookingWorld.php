<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Shop\BookingSettings;
use App\Models\Customer;
use App\Models\OpeningHour;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * A ready-made shop for booking feature tests (Europe/Rome):
 * - "now" = Monday 2027-01-04 09:00 local (08:00 UTC); target day Monday 2027-01-11 (CET, UTC+1);
 * - opening hours Monday–Saturday 09:00–18:00; settings: lead 60 min, 15-min grid, horizon 60 days,
 *   max 3 future bookings, auto-confirm, 24 h notice;
 * - service "Taglio" 30 min + 10 min buffer after, € 25,00, performed by Anna (sort 1) and Bruno (sort 2);
 * - customer linked to a verified user.
 */
final class BookingWorld
{
    public const string NOW = '2027-01-04 08:00:00';

    public const string DAY = '2027-01-11';

    public Shop $shop;

    public Service $service;

    public ShopMember $anna;

    public ShopMember $bruno;

    public Customer $customer;

    public User $user;

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function create(array $settings = []): self
    {
        CarbonImmutable::setTestNow(self::NOW);

        $world = new self;
        $world->shop = Shop::factory()->active()->create([
            'timezone' => 'Europe/Rome',
            'booking_settings' => BookingSettings::fromArray($settings + [
                'auto_confirm' => true,
                'cancellation_notice_hours' => 24,
                'booking_horizon_days' => 60,
                'min_lead_time_minutes' => 60,
                'slot_interval_minutes' => 15,
                'max_future_bookings_per_customer' => 3,
            ]),
        ]);

        foreach (range(1, 6) as $day) {
            OpeningHour::factory()->for($world->shop)->on($day, '09:00:00', '18:00:00')->create();
        }

        $world->service = Service::factory()->for($world->shop)->create([
            'name' => 'Taglio',
            'duration_minutes' => 30,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 10,
            'price_cents' => 2500,
            'vat_rate' => '22.00',
        ]);

        $world->anna = ShopMember::factory()->for($world->shop)->staff()->create(['display_name' => 'Anna', 'sort_order' => 1]);
        $world->bruno = ShopMember::factory()->for($world->shop)->staff()->create(['display_name' => 'Bruno', 'sort_order' => 2]);
        $world->assign($world->anna);
        $world->assign($world->bruno);

        $world->user = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);
        $world->customer = Customer::factory()->for($world->shop)->forUser($world->user)->create();

        return $world;
    }

    public function assign(ShopMember $member, ?Service $service = null): void
    {
        ($service ?? $this->service)->staff()->attach($member->id, ['shop_id' => $member->shop_id]);
    }

    /** Local Rome wall-clock time on the target day (or a full "Y-m-d H:i") as a UTC instant. */
    public static function at(string $time): CarbonImmutable
    {
        $value = strlen($time) <= 5 ? self::DAY.' '.$time : $time;

        return CarbonImmutable::parse($value, 'Europe/Rome')->utc();
    }
}
