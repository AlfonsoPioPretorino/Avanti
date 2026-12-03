<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Stringable;

/**
 * A half-open UTC time interval [start, end), with second precision. Immutable.
 * An interval with start == end is empty (IntervalSet drops it).
 */
final readonly class Interval implements Stringable
{
    public CarbonImmutable $start;

    public CarbonImmutable $end;

    /** Unix timestamps, for cheap comparisons. */
    public int $startTs;

    public int $endTs;

    public function __construct(CarbonImmutable $start, CarbonImmutable $end)
    {
        if ($end->lessThan($start)) {
            throw new InvalidArgumentException("Interval end [{$end->toIso8601String()}] is before its start [{$start->toIso8601String()}].");
        }

        $this->start = $start->utc();
        $this->end = $end->utc();
        $this->startTs = $this->start->getTimestamp();
        $this->endTs = $this->end->getTimestamp();
    }

    public static function fromTimestamps(int $start, int $end): self
    {
        return new self(CarbonImmutable::createFromTimestampUTC($start), CarbonImmutable::createFromTimestampUTC($end));
    }

    public function isEmpty(): bool
    {
        return $this->startTs >= $this->endTs;
    }

    public function lengthInMinutes(): int
    {
        return intdiv($this->endTs - $this->startTs, 60);
    }

    /** Half-open: [9, 10) and [10, 11) touch but do not overlap. Empty intervals overlap nothing. */
    public function overlaps(self $other): bool
    {
        return $this->startTs < $other->endTs && $other->startTs < $this->endTs
            && ! $this->isEmpty() && ! $other->isEmpty();
    }

    public function contains(self $other): bool
    {
        return $this->startTs <= $other->startTs && $other->endTs <= $this->endTs;
    }

    public function containsInstant(CarbonImmutable $instant): bool
    {
        $ts = $instant->getTimestamp();

        return $this->startTs <= $ts && $ts < $this->endTs;
    }

    public function intersect(self $other): ?self
    {
        $start = max($this->startTs, $other->startTs);
        $end = min($this->endTs, $other->endTs);

        return $start < $end ? self::fromTimestamps($start, $end) : null;
    }

    public function equals(self $other): bool
    {
        return $this->startTs === $other->startTs && $this->endTs === $other->endTs;
    }

    public function __toString(): string
    {
        return '['.$this->start->format('Y-m-d H:i:s').', '.$this->end->format('Y-m-d H:i:s').')';
    }
}
