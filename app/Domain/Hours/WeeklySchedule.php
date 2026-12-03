<?php

declare(strict_types=1);

namespace App\Domain\Hours;

use App\Models\OpeningHour;
use App\Models\WorkingHour;

/**
 * A recurring week of local time ranges: ISO day (1 = Monday … 7 = Sunday) => sorted, non-overlapping
 * list<TimeRange>. A day without ranges is closed / not working. Used for both shop opening hours
 * and staff working hours (breaks are the gaps between ranges).
 *
 * Immutable and always normalised: ranges are sorted by start; overlapping ranges are rejected
 * (adjacent ones such as 09:00–13:00 + 13:00–15:00 are allowed and kept as given).
 */
final readonly class WeeklySchedule
{
    /** @var array<int, list<TimeRange>> */
    private array $days;

    /**
     * @param  array<int, list<TimeRange>>  $days
     *
     * @throws InvalidSchedule
     */
    public function __construct(array $days)
    {
        $normalised = array_fill_keys(range(1, 7), []);

        foreach ($days as $day => $ranges) {
            if ($day < 1 || $day > 7) {
                throw InvalidSchedule::day($day);
            }

            usort($ranges, fn (TimeRange $a, TimeRange $b): int => [$a->startMinutes, $a->endMinutes] <=> [$b->startMinutes, $b->endMinutes]);

            for ($i = 1, $n = count($ranges); $i < $n; $i++) {
                if ($ranges[$i - 1]->overlaps($ranges[$i])) {
                    throw InvalidSchedule::overlap($day, $ranges[$i - 1], $ranges[$i]);
                }
            }

            $normalised[$day] = $ranges;
        }

        $this->days = $normalised;
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * From plain input, e.g. a form: [1 => [['start' => '09:00', 'end' => '13:00'], …], …]
     * (inner keys need not be sequential).
     *
     * @param  array<int, array<int, array{start: string, end: string}>>  $days
     *
     * @throws InvalidSchedule
     */
    public static function fromArray(array $days): self
    {
        $ranges = [];

        foreach ($days as $day => $dayRanges) {
            $ranges[(int) $day] = array_values(array_map(
                fn (array $range): TimeRange => TimeRange::fromStrings($range['start'], $range['end']),
                $dayRanges,
            ));
        }

        return new self($ranges);
    }

    /**
     * From opening_hours or working_hours rows (TIME columns read back as "HH:MM:SS").
     *
     * @param  iterable<OpeningHour|WorkingHour>  $rows
     *
     * @throws InvalidSchedule
     */
    public static function fromRows(iterable $rows): self
    {
        $ranges = [];

        foreach ($rows as $row) {
            $ranges[$row->day_of_week][] = $row instanceof OpeningHour
                ? TimeRange::fromStrings($row->opens_at, $row->closes_at)
                : TimeRange::fromStrings($row->starts_at, $row->ends_at);
        }

        return new self($ranges);
    }

    /**
     * @return list<TimeRange>
     */
    public function forDay(int $isoDay): array
    {
        if ($isoDay < 1 || $isoDay > 7) {
            throw InvalidSchedule::day($isoDay);
        }

        return $this->days[$isoDay];
    }

    public function isOpenOn(int $isoDay): bool
    {
        return $this->forDay($isoDay) !== [];
    }

    public function isEmpty(): bool
    {
        foreach ($this->days as $ranges) {
            if ($ranges !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, list<TimeRange>> all seven days, 1 … 7
     */
    public function days(): array
    {
        return $this->days;
    }

    /**
     * Rows ready to insert: list of [day_of_week, start "HH:MM", end "HH:MM"], in day and time order.
     *
     * @return list<array{day_of_week: int, start: string, end: string}>
     */
    public function toRows(): array
    {
        $rows = [];

        foreach ($this->days as $day => $ranges) {
            foreach ($ranges as $range) {
                $rows[] = ['day_of_week' => $day, 'start' => $range->start(), 'end' => $range->end()];
            }
        }

        return $rows;
    }

    /**
     * @return array<int, list<array{start: string, end: string}>>
     */
    public function toArray(): array
    {
        return array_map(
            fn (array $ranges): array => array_map(fn (TimeRange $range): array => $range->toArray(), $ranges),
            $this->days,
        );
    }

    /**
     * ISO days on which some range of this schedule is not fully inside a range of $bounds (e.g. staff
     * working hours outside the shop opening hours). Used for warnings only: see EffectiveSchedule.
     *
     * @return list<int>
     */
    public function daysOutside(self $bounds): array
    {
        $days = [];

        foreach ($this->days as $day => $ranges) {
            foreach ($ranges as $range) {
                $inside = array_filter($bounds->forDay($day), fn (TimeRange $bound): bool => $bound->contains($range));

                if ($inside === []) {
                    $days[] = $day;

                    break;
                }
            }
        }

        return $days;
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }
}
