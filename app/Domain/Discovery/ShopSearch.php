<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Geo\Distance;
use App\Domain\Geo\MapBounds;
use App\Domain\Ratings\RatingRules;
use App\Domain\Ratings\RatingScore;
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
 *   coordinates are left out. The city-name filter is not applied around a city (neighbouring towns count);
 * - map area (optional, "Cerca in quest'area", docs/08-MAP-SEARCH.md): only shops inside the box, nearest
 *   to its centre first, with `distance_km`. Replaces the area and the city filter.
 *
 * Sort: by name (or nearest first in a distance search); "Più votati" ranks shops with at least
 * RatingRules::MIN_FOR_AVERAGE ratings by the weighted score (RatingScore), ties by count, then the others by name.
 *
 * Matching is case- and accent-insensitive thanks to the utf8mb4_unicode_ci collation ("forli" finds "Forlì").
 */
final class ShopSearch
{
    public const int MAX_TERM_LENGTH = 100;

    /** `?ordine=voto` "Più votati" (docs/09-RATINGS.md §4). */
    public const string SORT_TOP_RATED = 'voto';

    /** @var list<string> */
    public const array SORTS = ['', self::SORT_TOP_RATED];

    /**
     * @return Builder<Shop>
     */
    public function query(?string $text, ?string $city, ?string $categorySlug, ?SearchArea $area = null, ?MapBounds $bounds = null, string $sort = ''): Builder
    {
        $area = $bounds === null ? $area : null;
        $text = self::clean($text);
        $city = $area === null && $bounds === null ? self::clean($city) : null;
        $categorySlug = self::clean($categorySlug);

        return Shop::query()
            ->select('shops.*')
            ->publiclyVisible()
            ->when($area !== null, fn (Builder $query) => Distance::within($query, $area->origin, $area->radiusKm, 'shops.latitude', 'shops.longitude'))
            ->when($bounds !== null, fn (Builder $query) => Distance::inside($query, $bounds, 'shops.latitude', 'shops.longitude'))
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
            ->orderBy('shops.id')
            ->when($sort === self::SORT_TOP_RATED, fn (Builder $query) => self::topRated($query));
    }

    /**
     * "Più votati": ranked shops (≥ MIN_FOR_AVERAGE ratings) by weighted score, then by count; the others
     * follow by name (MySQL puts the NULLs of the CASE last in a descending order).
     *
     * @param  Builder<Shop>  $query
     * @return Builder<Shop>
     */
    private static function topRated(Builder $query): Builder
    {
        $min = RatingRules::MIN_FOR_AVERAGE;
        $weight = RatingRules::SCORE_WEIGHT;

        return $query->reorder()
            ->orderByRaw('CASE WHEN shops.rating_count >= ? THEN '.RatingScore::sql().' END DESC', [$min, $weight, RatingScore::platformMean(), $weight])
            ->orderByRaw('CASE WHEN shops.rating_count >= ? THEN shops.rating_count END DESC', [$min])
            ->orderBy('shops.name')
            ->orderBy('shops.id');
    }

    /**
     * Map pins for the same filters (docs/08-MAP-SEARCH.md §4): located shops only, compact rows, at most
     * `$limit` (nearest first for a distance search, else by name). `capped` = there were more.
     *
     * @return array{pins: list<array{slug: string, name: string, lat: float, lng: float}>, capped: bool}
     */
    public function pins(?string $text, ?string $city, ?string $categorySlug, ?SearchArea $area, ?MapBounds $bounds, int $limit): array
    {
        $query = $this->query($text, $city, $categorySlug, $area, $bounds)
            ->setEagerLoads([])
            ->whereNotNull('shops.latitude')
            ->whereNotNull('shops.longitude')
            ->limit($limit + 1)
            ->toBase();

        // Compact columns instead of `shops.*`, keeping the distance column a near/area search orders by.
        $query->columns = [
            'shops.id', 'shops.slug', 'shops.name', 'shops.latitude', 'shops.longitude',
            ...array_values(array_filter($query->columns ?? [], fn (mixed $column): bool => $column !== 'shops.*')),
        ];
        $rows = $query->get();

        return [
            'pins' => $rows->take($limit)->map(fn (object $row): array => [
                'slug' => (string) $row->slug,
                'name' => (string) $row->name,
                'lat' => (float) $row->latitude,
                'lng' => (float) $row->longitude,
            ])->values()->all(),
            'capped' => $rows->count() > $limit,
        ];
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
