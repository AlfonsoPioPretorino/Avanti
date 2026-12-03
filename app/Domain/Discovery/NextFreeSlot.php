<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Booking\Availability;
use App\Domain\Booking\ShopCalendar;
use App\Models\Service;
use App\Models\Shop;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * "Prossimo slot libero" in search results (docs/01-PRODUCT-SPEC.md §4.2) — best effort:
 * the first online slot, for "anyone", of the shop's shortest bookable service within the next
 * 7 shop-local days (today included). Read-only, through the booking engine (Availability).
 *
 * Cost: ~10 queries per shop, so callers compute it only for the current results page and the
 * result is cached for 60 s per shop (database cache; stored as an ISO string, "" = none).
 */
final class NextFreeSlot
{
    public const int DAYS = 7;

    public const int CACHE_SECONDS = 60;

    public function __construct(private readonly Availability $availability) {}

    /**
     * @param  iterable<Shop>  $shops  ideally with `services` eager-loaded via ShopSearch::bookableServices()
     * @return array<int, CarbonImmutable|null> shop id => first free slot start (UTC)
     */
    public function forShops(iterable $shops, ?CarbonImmutable $now = null): array
    {
        $result = [];

        foreach ($shops as $shop) {
            $result[$shop->id] = $this->forShop($shop, $now);
        }

        return $result;
    }

    public function forShop(Shop $shop, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        $now ??= CarbonImmutable::now();

        $cached = Cache::remember(self::cacheKey($shop), self::CACHE_SECONDS, function () use ($shop, $now): string {
            return $this->compute($shop, $now)?->toIso8601String() ?? '';
        });

        return $cached !== '' ? CarbonImmutable::parse($cached)->utc() : null;
    }

    /**
     * Short customer copy: "oggi alle 10:30", "domani alle 10:30", "mer 13/01 alle 10:30" (shop timezone).
     */
    public static function label(CarbonImmutable $slot, string $timezone, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();
        $day = $slot->setTimezone($timezone)->toDateString();
        $today = $now->setTimezone($timezone)->toDateString();
        $time = DateFormat::time($slot, $timezone);

        return match ($day) {
            $today => __('search.next_slot.today', ['time' => $time]),
            ShopCalendar::addDays($today, 1) => __('search.next_slot.tomorrow', ['time' => $time]),
            default => __('search.next_slot.on', [
                'day' => DateFormat::weekdayShort($slot, $timezone).' '.$slot->setTimezone($timezone)->format('d/m'),
                'time' => $time,
            ]),
        };
    }

    public static function cacheKey(Shop $shop): string
    {
        return 'discovery:next-slot:'.$shop->id;
    }

    private function compute(Shop $shop, CarbonImmutable $now): ?CarbonImmutable
    {
        $service = $this->service($shop);

        if ($service === null) {
            return null;
        }

        $today = $now->setTimezone($shop->timezone)->toDateString();
        $days = $this->availability->daysWithAvailability($shop, $service, null, $today, self::DAYS, $now);

        foreach ($days as $date => $hasSlots) {
            if ($hasSlots) {
                $slots = $this->availability->slotsForDay($shop, $service, null, $date, $now);

                return isset($slots[0]) ? $slots[0]->startsAt : null;
            }
        }

        return null;
    }

    private function service(Shop $shop): ?Service
    {
        if (! $shop->relationLoaded('services')) {
            $shop->load(ShopSearch::bookableServices());
        }

        /** @var Collection<int, Service> $services */
        $services = $shop->getRelation('services');

        return $services->first();
    }
}
