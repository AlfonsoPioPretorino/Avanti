<?php

declare(strict_types=1);

use App\Domain\Geo\MapBounds;

/*
| "Cerca in quest'area" box (docs/08-MAP-SEARCH.md §3.5): untrusted input, validated and clamped to Italy.
*/

it('parses, rounds and serialises a box over Milan', function () {
    $bounds = MapBounds::fromString('45.40123456,9.10,45.52,9.28');

    expect($bounds)->not->toBeNull()
        ->and($bounds->toArray())->toBe(['south' => 45.4012, 'west' => 9.1, 'north' => 45.52, 'east' => 9.28])
        ->and($bounds->toString())->toBe('45.4012,9.1,45.52,9.28')
        ->and($bounds->centre()->latitude)->toEqualWithDelta(45.4606, 1e-9)
        ->and($bounds->centre()->longitude)->toEqualWithDelta(9.19, 1e-9)
        ->and(MapBounds::fromString($bounds->toString())?->toArray())->toBe($bounds->toArray());
});

it('ignores malformed, inverted or non-finite boxes', function (string $value) {
    expect(MapBounds::fromString($value))->toBeNull();
})->with([
    'empty' => '',
    'three numbers' => '45,9,46',
    'five numbers' => '45,9,46,10,11',
    'text' => 'a,b,c,d',
    'south above north' => '45.6,9.1,45.4,9.3',
    'west after east' => '45.4,9.3,45.6,9.1',
    'zero height' => '45.4,9.1,45.4,9.3',
    'out of range' => '-95,9,45,10',
    'infinite' => 'INF,9,45,10',
]);

it('ignores boxes larger than the configured diagonal', function () {
    config(['geo.search_map.max_area_km' => 400]);

    expect(MapBounds::tryFrom(44.0, 8.0, 46.0, 11.0))->not->toBeNull()   // ~330 km
        ->and(MapBounds::tryFrom(40.0, 8.0, 46.0, 14.0))->toBeNull();     // ~830 km
});

it('clamps a box across the border to Italy and drops one entirely outside', function () {
    // Lake Como up to Switzerland: the part north of Italy's edge is cut off.
    $border = MapBounds::tryFrom(45.7, 8.8, 47.5, 9.4);

    expect($border?->toArray())->toBe(['south' => 45.7, 'west' => 8.8, 'north' => MapBounds::ITALY_NORTH, 'east' => 9.4])
        ->and(MapBounds::tryFrom(48.0, 2.0, 49.0, 3.0))->toBeNull()        // Paris: nothing left inside Italy
        ->and(MapBounds::tryFrom(47.2, 9.0, 47.5, 9.5))->toBeNull();       // north of the edge only
});
