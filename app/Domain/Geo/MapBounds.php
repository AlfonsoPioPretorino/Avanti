<?php

declare(strict_types=1);

namespace App\Domain\Geo;

/**
 * The visible area of the search map ("Cerca in quest'area", docs/08-MAP-SEARCH.md §3.3, §3.5):
 * a south-west / north-east box, clamped to Italy, 4 decimals (~11 m). Serialised in the URL as
 * `?area=south,west,north,east`. Built only from an explicit area search, never from "Vicino a me".
 */
final readonly class MapBounds
{
    /** Italy (with its islands), slightly padded: the search never needs anything outside it. */
    public const float ITALY_SOUTH = 35.4;

    public const float ITALY_NORTH = 47.1;

    public const float ITALY_WEST = 6.6;

    public const float ITALY_EAST = 18.6;

    public const int DECIMALS = 4;

    private function __construct(
        public float $south,
        public float $west,
        public float $north,
        public float $east,
    ) {}

    /**
     * Null for anything malformed, inverted, outside Italy or larger than `geo.search_map.max_area_km`
     * (diagonal, measured before clamping): untrusted input is ignored silently.
     */
    public static function tryFrom(mixed $south, mixed $west, mixed $north, mixed $east): ?self
    {
        foreach ([$south, $west, $north, $east] as $value) {
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                return null;
            }
        }

        [$south, $west, $north, $east] = [(float) $south, (float) $west, (float) $north, (float) $east];

        if ($south >= $north || $west >= $east || $south < -90 || $north > 90 || $west < -180 || $east > 180) {
            return null;
        }

        $diagonal = Distance::km(new Coordinates($south, $west), new Coordinates($north, $east));

        if ($diagonal > (float) config('geo.search_map.max_area_km')) {
            return null;
        }

        // Keep only the part inside Italy; nothing left = not a search we can run.
        $south = round(max($south, self::ITALY_SOUTH), self::DECIMALS);
        $north = round(min($north, self::ITALY_NORTH), self::DECIMALS);
        $west = round(max($west, self::ITALY_WEST), self::DECIMALS);
        $east = round(min($east, self::ITALY_EAST), self::DECIMALS);

        if ($south >= $north || $west >= $east) {
            return null;
        }

        return new self($south, $west, $north, $east);
    }

    /** From the `area` URL parameter ("south,west,north,east"). */
    public static function fromString(?string $value): ?self
    {
        $parts = explode(',', trim((string) $value));

        return count($parts) === 4 ? self::tryFrom(...$parts) : null;
    }

    public function centre(): Coordinates
    {
        return new Coordinates(($this->south + $this->north) / 2, ($this->west + $this->east) / 2);
    }

    public function toString(): string
    {
        return implode(',', array_map(
            fn (float $value): string => rtrim(rtrim(number_format($value, self::DECIMALS, '.', ''), '0'), '.'),
            [$this->south, $this->west, $this->north, $this->east],
        ));
    }

    /**
     * @return array{south: float, west: float, north: float, east: float}
     */
    public function toArray(): array
    {
        return ['south' => $this->south, 'west' => $this->west, 'north' => $this->north, 'east' => $this->east];
    }
}
