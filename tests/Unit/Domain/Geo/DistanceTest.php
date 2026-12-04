<?php

declare(strict_types=1);

use App\Domain\Geo\Coordinates;
use App\Domain\Geo\Distance;

$duomo = fn (): Coordinates => new Coordinates(45.4642, 9.1900);        // Milano, Duomo
$bologna = fn (): Coordinates => new Coordinates(44.4949, 11.3426);     // Bologna, Piazza Maggiore

it('computes great-circle distances with Haversine', function () use ($duomo, $bologna) {
    expect(Distance::km($duomo(), $duomo()))->toBe(0.0)
        ->and(Distance::km($duomo(), $bologna()))->toEqualWithDelta(200.6, 0.5)
        ->and(Distance::km($bologna(), $duomo()))->toEqualWithDelta(Distance::km($duomo(), $bologna()), 1e-9)
        // One degree of latitude ≈ 111.2 km anywhere.
        ->and(Distance::km(new Coordinates(0, 0), new Coordinates(1, 0)))->toEqualWithDelta(111.19, 0.01)
        // Antipodes: half the circumference, no NaN from rounding.
        ->and(Distance::km(new Coordinates(0, 0), new Coordinates(0, 180)))->toEqualWithDelta(M_PI * Distance::EARTH_RADIUS_KM, 0.01);
});

it('builds a bounding box that contains every point within the radius', function () use ($duomo) {
    $origin = $duomo();
    $box = Distance::boundingBox($origin, 10);

    // Points 9.99 km away in the four directions (and diagonally) fall inside the box.
    foreach ([0, 45, 90, 135, 180, 225, 270, 315] as $bearing) {
        $point = destination($origin, $bearing, 9.99);
        expect(Distance::km($origin, $point))->toBeLessThan(10.0)
            ->and($point->latitude)->toBeBetween($box['min_lat'], $box['max_lat'])
            ->and($point->longitude)->toBeBetween($box['min_lng'], $box['max_lng']);
    }

    // Longitude span is wider than latitude span at 45°N.
    expect($box['max_lng'] - $box['min_lng'])->toBeGreaterThan($box['max_lat'] - $box['min_lat']);
});

it('clamps the bounding box near the poles', function () {
    $box = Distance::boundingBox(new Coordinates(89.99, 0), 50);

    expect($box['max_lat'])->toBe(90.0)
        ->and($box['min_lng'])->toBe(-180.0)
        ->and($box['max_lng'])->toBe(180.0);
});

it('formats distances in Italian', function (float $km, string $label) {
    expect(Distance::label($km))->toBe($label);
})->with([
    'metres' => [0.432, 'a 450 m'],
    'very close' => [0.01, 'a 50 m'],
    'one decimal' => [2.34, 'a 2,3 km'],
    'rounded up' => [9.96, 'a 10 km'],
    'whole km from 10' => [12.6, 'a 13 km'],
    'thousands' => [1234.4, 'a 1.234 km'],
]);

it('validates coordinates', function () {
    expect(Coordinates::tryFrom('45.1', '9.2'))->toEqual(new Coordinates(45.1, 9.2))
        ->and(Coordinates::tryFrom(null, 9))->toBeNull()
        ->and(Coordinates::tryFrom('abc', 9))->toBeNull()
        ->and(Coordinates::tryFrom(91, 9))->toBeNull()
        ->and(Coordinates::tryFrom(45, -181))->toBeNull()
        ->and(Coordinates::tryFrom(INF, 9))->toBeNull()
        ->and((new Coordinates(45.46421, 9.18999))->rounded(3))->toEqual(new Coordinates(45.464, 9.19));
});

/** Point at `$km` from `$origin` along `$bearing` degrees (spherical Earth). */
function destination(Coordinates $origin, float $bearing, float $km): Coordinates
{
    $d = $km / Distance::EARTH_RADIUS_KM;
    $b = deg2rad($bearing);
    $lat1 = deg2rad($origin->latitude);
    $lng1 = deg2rad($origin->longitude);
    $lat2 = asin(sin($lat1) * cos($d) + cos($lat1) * sin($d) * cos($b));
    $lng2 = $lng1 + atan2(sin($b) * sin($d) * cos($lat1), cos($d) - sin($lat1) * sin($lat2));

    return new Coordinates(rad2deg($lat2), rad2deg($lng2));
}
