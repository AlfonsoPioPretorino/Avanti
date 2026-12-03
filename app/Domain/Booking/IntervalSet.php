<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use Stringable;

/**
 * A set of UTC instants stored as sorted, disjoint, non-adjacent half-open intervals
 * (touching intervals are merged: [9, 10) ∪ [10, 11) = [9, 11)). Immutable.
 */
final readonly class IntervalSet implements Stringable
{
    /** @var list<Interval> */
    private array $intervals;

    /**
     * @param  iterable<Interval>  $intervals  any order, may overlap; empty intervals are dropped
     */
    public function __construct(iterable $intervals = [])
    {
        $pairs = [];

        foreach ($intervals as $interval) {
            if (! $interval->isEmpty()) {
                $pairs[] = [$interval->startTs, $interval->endTs, $interval];
            }
        }

        usort($pairs, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        /** @var list<array{0: int, 1: int, 2: Interval|null}> $merged */
        $merged = [];

        foreach ($pairs as [$start, $end, $interval]) {
            $last = count($merged) - 1;

            if ($last >= 0 && $start <= $merged[$last][1]) {
                if ($end > $merged[$last][1]) {
                    $merged[$last] = [$merged[$last][0], $end, null];
                }

                continue;
            }

            $merged[] = [$start, $end, $interval];
        }

        $this->intervals = array_map(
            fn (array $m): Interval => $m[2] ?? Interval::fromTimestamps($m[0], $m[1]),
            $merged,
        );
    }

    public static function empty(): self
    {
        return new self;
    }

    public static function of(Interval ...$intervals): self
    {
        return new self($intervals);
    }

    /**
     * @return list<Interval>
     */
    public function intervals(): array
    {
        return $this->intervals;
    }

    public function isEmpty(): bool
    {
        return $this->intervals === [];
    }

    public function union(self $other): self
    {
        return new self([...$this->intervals, ...$other->intervals]);
    }

    public function intersect(self $other): self
    {
        $result = [];
        [$a, $b] = [$this->intervals, $other->intervals];
        [$i, $j] = [0, 0];

        while ($i < count($a) && $j < count($b)) {
            $piece = $a[$i]->intersect($b[$j]);

            if ($piece !== null) {
                $result[] = $piece;
            }

            if ($a[$i]->endTs < $b[$j]->endTs) {
                $i++;
            } else {
                $j++;
            }
        }

        return new self($result);
    }

    public function subtract(self $other): self
    {
        $result = [];

        foreach ($this->intervals as $interval) {
            $cursor = $interval->startTs;

            foreach ($other->intervals as $cut) {
                if ($cut->endTs <= $cursor) {
                    continue;
                }

                if ($cut->startTs >= $interval->endTs) {
                    break;
                }

                if ($cut->startTs > $cursor) {
                    $result[] = Interval::fromTimestamps($cursor, $cut->startTs);
                }

                $cursor = max($cursor, $cut->endTs);
            }

            if ($cursor < $interval->endTs) {
                $result[] = $cursor === $interval->startTs ? $interval : Interval::fromTimestamps($cursor, $interval->endTs);
            }
        }

        return new self($result);
    }

    /** True when $interval lies entirely inside ONE interval of the set. */
    public function contains(Interval $interval): bool
    {
        foreach ($this->intervals as $candidate) {
            if ($candidate->startTs > $interval->startTs) {
                return false;
            }

            if ($candidate->contains($interval)) {
                return true;
            }
        }

        return false;
    }

    public function overlaps(Interval $interval): bool
    {
        foreach ($this->intervals as $candidate) {
            if ($candidate->overlaps($interval)) {
                return true;
            }
        }

        return false;
    }

    public function equals(self $other): bool
    {
        if (count($this->intervals) !== count($other->intervals)) {
            return false;
        }

        foreach ($this->intervals as $k => $interval) {
            if (! $interval->equals($other->intervals[$k])) {
                return false;
            }
        }

        return true;
    }

    public function __toString(): string
    {
        return implode(' ∪ ', array_map(fn (Interval $i): string => (string) $i, $this->intervals)) ?: '∅';
    }
}
