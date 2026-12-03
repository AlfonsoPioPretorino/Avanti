<?php

declare(strict_types=1);

namespace App\Domain\Hours;

use Stringable;

/**
 * A local wall-clock range within one day, half-open [start, end), e.g. 09:00–13:00.
 *
 * - Interpreted in the shop timezone; it is NOT an instant. Conversion to UTC happens only when the
 *   range is applied to a concrete date (see LocalDateTime and docs/04-BOOKING-ENGINE.md §2).
 * - start < end and both within 00:00–23:59: overnight ranges (e.g. 22:00–02:00) and an end of
 *   24:00 are not supported in the MVP (appointments never span midnight). Split such hours by day.
 * - Minute precision; the UI restricts input to 5-minute steps.
 */
final readonly class TimeRange implements Stringable
{
    private function __construct(
        public int $startMinutes,
        public int $endMinutes,
    ) {}

    /**
     * @param  string  $start  "HH:MM" or "HH:MM:SS" (DB TIME; seconds must be 00)
     * @param  string  $end  same format as $start
     *
     * @throws InvalidSchedule
     */
    public static function fromStrings(string $start, string $end): self
    {
        $startMinutes = self::parse($start);
        $endMinutes = self::parse($end);

        if ($startMinutes >= $endMinutes) {
            throw InvalidSchedule::order($start, $end);
        }

        return new self($startMinutes, $endMinutes);
    }

    /**
     * Minutes since local midnight for "HH:MM" / "HH:MM:00".
     *
     * @throws InvalidSchedule
     */
    public static function parse(string $value): int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', $value, $m) !== 1) {
            throw InvalidSchedule::format($value);
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    public static function isValidTime(string $value): bool
    {
        return preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', $value) === 1;
    }

    /** "09:00" */
    public function start(): string
    {
        return self::format($this->startMinutes);
    }

    /** "13:00" */
    public function end(): string
    {
        return self::format($this->endMinutes);
    }

    public function durationMinutes(): int
    {
        return $this->endMinutes - $this->startMinutes;
    }

    /** Half-open: 09:00–13:00 and 13:00–15:00 touch but do not overlap. */
    public function overlaps(self $other): bool
    {
        return $this->startMinutes < $other->endMinutes && $other->startMinutes < $this->endMinutes;
    }

    public function contains(self $other): bool
    {
        return $this->startMinutes <= $other->startMinutes && $other->endMinutes <= $this->endMinutes;
    }

    public function equals(self $other): bool
    {
        return $this->startMinutes === $other->startMinutes && $this->endMinutes === $other->endMinutes;
    }

    /**
     * @return array{start: string, end: string}
     */
    public function toArray(): array
    {
        return ['start' => $this->start(), 'end' => $this->end()];
    }

    public function __toString(): string
    {
        return $this->start().'–'.$this->end();
    }

    private static function format(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
