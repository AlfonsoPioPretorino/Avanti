<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Geo\Distance;
use App\Models\Service;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Public shop search for `/cerca` (docs/01-PRODUCT-SPEC.md §4.2). Only publicly visible shops
 * (active + published, not soft-deleted).
 *
 * - text: shop name, description or the name of an active service (substring);
 * - city: substring of `shops.city`;
 * - category: platform category slug;
 * - area (optional): only shops within the radius of the origin, nearest first, with the distance in
 *   km as `distance_km` (Haversine in SQL behind a bounding box on the indexed lat/lng). Shops without
 *   coordinates are left out. The city-name filter is not applied around a city (neighbouring towns count).
 *
 * Matching is case- and accent-insensitive thanks to the utf8mb4_unicode_ci collation ("forli" finds "Forlì").
 */
final class ShopSearch
{
    public const int MAX_TERM_LENGTH = 100;

    /**
     * @return Builder<Shop>
     */
    public function query(?string $text, ?string $city, ?string $categorySlug, ?SearchArea $area = null): Builder
    {
        $text = self::clean($text);
        $city = $area === null ? self::clean($city) : null;
        $categorySlug = self::clean($categorySlug);

        return Shop::query()
            ->select('shops.*')
            ->publiclyVisible()
            ->when($area !== null, fn (Builder $query) => Distance::within($query, $area->origin, $area->radiusKm, 'shops.latitude', 'shops.longitude'))
            ->with(['category:id,name,slug,is_health'])
            ->when($text !== null, function (Builder $query) use ($text): void {
                $like = self::like((string) $text);

                $query->where(function (Builder $query) use ($like): void {
                    $query->where('shops.name', 'like', $like)
                        ->orWhere('shops.description', 'like', $like)
                        ->orWhereHas('services', fn (Builder $services) => $services->where('is_active', true)->where('name', 'like', $like));
                });
            })
            ->when($city !== null, fn (Builder $query) => $query->where('shops.city', 'like', self::like((string) $city)))
            ->when($categorySlug !== null, fn (Builder $query) => $query->whereHas('category', fn (Builder $category) => $category->where('slug', $categorySlug)))
            ->orderBy('shops.name')
            ->orderBy('shops.id');
    }

    /**
     * Eager-load constraint for the services used by NextFreeSlot: active services with at least one
     * active, bookable member, shortest first.
     *
     * @return array<string, \Closure(HasMany<Service, Shop>): mixed>
     */
    public static function bookableServices(): array
    {
        return [
            'services' => fn (HasMany $services) => $services
                ->where('is_active', true)
                ->whereHas('staff', fn (Builder $staff) => $staff
                    ->where('shop_members.is_active', true)
                    ->where('shop_members.is_bookable', true))
                ->orderBy('duration_minutes')
                ->orderBy('sort_order')
                ->orderBy('id'),
        ];
    }

    /** Trimmed, length-capped input; null when empty. */
    public static function clean(?string $value): ?string
    {
        $value = trim(mb_substr((string) $value, 0, self::MAX_TERM_LENGTH));

        return $value === '' ? null : $value;
    }

    private static function like(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }
}
