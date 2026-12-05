<?php

declare(strict_types=1);

namespace App\Domain\Geo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Great-circle distances (Haversine, mean Earth radius). The same formula runs in PHP (labels, tests)
 * and in MySQL (search ordering), always behind a bounding-box prefilter on the indexed lat/lng columns.
 */
final class Distance
{
    public const float EARTH_RADIUS_KM = 6371.0;

    /** Kilometres per degree of latitude (and of longitude at the equator). */
    private const float KM_PER_DEGREE = 111.195;

    public static function km(Coordinates $from, Coordinates $to): float
    {
        $dLat = deg2rad($to->latitude - $from->latitude);
        $dLng = deg2rad($to->longitude - $from->longitude);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($from->latitude)) * cos(deg2rad($to->latitude)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }

    /**
     * Smallest lat/lng box containing every point within `$radiusKm` of `$origin` (slightly larger
     * is fine: the exact distance is checked afterwards).
     *
     * @return array{min_lat: float, max_lat: float, min_lng: float, max_lng: float}
     */
    public static function boundingBox(Coordinates $origin, float $radiusKm): array
    {
        $dLat = $radiusKm / self::KM_PER_DEGREE;
        $cos = cos(deg2rad($origin->latitude));
        // Near the poles the longitude span explodes: take the whole range.
        $dLng = $cos < 0.01 ? 180.0 : $radiusKm / (self::KM_PER_DEGREE * $cos);

        return [
            'min_lat' => max(-90.0, $origin->latitude - $dLat),
            'max_lat' => min(90.0, $origin->latitude + $dLat),
            'min_lng' => max(-180.0, $origin->longitude - $dLng),
            'max_lng' => min(180.0, $origin->longitude + $dLng),
        ];
    }

    /**
     * Restricts the query to rows within `$radiusKm` of `$origin`, adds the distance as `$alias` (km)
     * and orders by it (nearest first). Rows without coordinates are excluded.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function within(Builder $query, Coordinates $origin, float $radiusKm, string $latColumn, string $lngColumn, string $alias = 'distance_km'): Builder
    {
        $box = self::boundingBox($origin, $radiusKm);
        $sql = self::sql($latColumn, $lngColumn);
        $bindings = [$origin->latitude, $origin->latitude, $origin->longitude];

        return self::orderedFrom($query, $origin, $latColumn, $lngColumn, $alias)
            ->whereBetween($latColumn, [$box['min_lat'], $box['max_lat']])
            ->whereBetween($lngColumn, [$box['min_lng'], $box['max_lng']])
            ->whereRaw("{$sql} <= ?", [...$bindings, $radiusKm]);
    }

    /**
     * Restricts the query to rows inside the map area, adds the distance from its centre as `$alias` (km)
     * and orders by it (nearest first). Uses the (`latitude`, `longitude`) index.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function inside(Builder $query, MapBounds $bounds, string $latColumn, string $lngColumn, string $alias = 'distance_km'): Builder
    {
        return self::orderedFrom($query, $bounds->centre(), $latColumn, $lngColumn, $alias)
            ->whereBetween($latColumn, [$bounds->south, $bounds->north])
            ->whereBetween($lngColumn, [$bounds->west, $bounds->east]);
    }

    /**
     * Adds the distance from `$origin` as `$alias` (km) and orders by it, nearest first.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function orderedFrom(Builder $query, Coordinates $origin, string $latColumn, string $lngColumn, string $alias): Builder
    {
        return $query
            ->selectRaw(self::sql($latColumn, $lngColumn)." as {$alias}", [$origin->latitude, $origin->latitude, $origin->longitude])
            ->orderBy($alias);
    }

    /** "a 2,3 km" / "a 450 m". */
    public static function label(float $km): string
    {
        if ($km < 0.975) { // from 975 m on, "a 1,0 km" rather than "a 1000 m"
            return __('maps.distance.m', ['distance' => max(50, (int) (round($km * 1000 / 50) * 50))]);
        }

        $decimals = round($km, 1) < 10 ? 1 : 0;

        return __('maps.distance.km', ['distance' => number_format($km, $decimals, ',', '.')]);
    }

    /** Haversine in SQL; bindings: origin latitude, origin latitude, origin longitude. */
    private static function sql(string $latColumn, string $lngColumn): string
    {
        $r = self::EARTH_RADIUS_KM;

        return "({$r} * 2 * ASIN(LEAST(1, SQRT(POWER(SIN(RADIANS({$latColumn} - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS({$latColumn})) * POWER(SIN(RADIANS({$lngColumn} - ?) / 2), 2)))))";
    }
}
