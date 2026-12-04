<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use App\Domain\Hours\LocalDateTime;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The period of the shop statistics: whole local days [from, to] (inclusive) in the shop timezone,
 * read on the UTC column `starts_at` as the half-open range [utcStart, utcEnd).
 *
 * Presets are "the last N days including today" (`30`, `90`, `365`). A custom period needs
 * from ≤ to ≤ today and at most MAX_DAYS days. Local midnight always exists in Europe/Rome (DST
 * changes at 02:00/03:00), and LocalDateTime handles the general case, so DST days simply last
 * 23 or 25 hours inside the range.
 */
final readonly class AnalyticsPeriod
{
    public const string PRESET_30 = '30';

    public const string PRESET_90 = '90';

    public const string PRESET_365 = '365';

    public const string CUSTOM = 'personalizzato';

    public const string DEFAULT = self::PRESET_30;

    /** Longest custom period (a leap year). */
    public const int MAX_DAYS = 366;

    /** @var list<string> */
    public const array PRESETS = [self::PRESET_30, self::PRESET_90, self::PRESET_365];

    private function __construct(
        public string $from,
        public string $to,
        public string $timezone,
    ) {}

    /** The last $days local days, today included. */
    public static function lastDays(int $days, string $timezone, ?CarbonImmutable $now = null): self
    {
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException("Invalid number of days [{$days}].");
        }

        $today = ($now ?? CarbonImmutable::now())->setTimezone($timezone)->startOfDay();

        return new self($today->subDays($days - 1)->format('Y-m-d'), $today->format('Y-m-d'), $timezone);
    }

    public static function preset(string $preset, string $timezone, ?CarbonImmutable $now = null): self
    {
        if (! in_array($preset, self::PRESETS, true)) {
            throw new InvalidArgumentException("Unknown period preset [{$preset}].");
        }

        return self::lastDays((int) $preset, $timezone, $now);
    }

    /**
     * @param  string  $from  "Y-m-d" (local)
     * @param  string  $to  "Y-m-d" (local)
     *
     * @throws InvalidArgumentException with a reason code as message: `invalid`, `order`, `future`, `too_long`
     */
    public static function custom(string $from, string $to, string $timezone, ?CarbonImmutable $now = null): self
    {
        if (! self::isDate($from) || ! self::isDate($to)) {
            throw new InvalidArgumentException('invalid');
        }

        if ($from > $to) {
            throw new InvalidArgumentException('order');
        }

        $today = ($now ?? CarbonImmutable::now())->setTimezone($timezone)->format('Y-m-d');

        if ($to > $today) {
            throw new InvalidArgumentException('future');
        }

        $period = new self($from, $to, $timezone);

        if ($period->days() > self::MAX_DAYS) {
            throw new InvalidArgumentException('too_long');
        }

        return $period;
    }

    public function utcStart(): CarbonImmutable
    {
        return LocalDateTime::startOfDayUtc($this->from, $this->timezone);
    }

    /** Local midnight after the last day, in UTC (exclusive end). */
    public function utcEnd(): CarbonImmutable
    {
        $next = CarbonImmutable::createFromFormat('!Y-m-d', $this->to, 'UTC');
        assert($next instanceof CarbonImmutable);

        return LocalDateTime::startOfDayUtc($next->addDay()->format('Y-m-d'), $this->timezone);
    }

    /** Number of local days, both ends included. */
    public function days(): int
    {
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $this->from, 'UTC');
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $this->to, 'UTC');
        assert($from instanceof CarbonImmutable && $to instanceof CarbonImmutable);

        return (int) $from->diffInDays($to) + 1;
    }

    /** First and last local day as dates at local midnight (for display). */
    public function fromDate(): CarbonImmutable
    {
        return $this->utcStart()->setTimezone($this->timezone);
    }

    public function toDate(): CarbonImmutable
    {
        return LocalDateTime::startOfDayUtc($this->to, $this->timezone)->setTimezone($this->timezone);
    }

    private static function isDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value;
    }
}
