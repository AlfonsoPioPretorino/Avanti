<?php

declare(strict_types=1);

namespace App\Domain\Hours;

use InvalidArgumentException;

/**
 * A time range or weekly schedule breaks one of the rules of App\Domain\Hours. `reason` is a stable
 * code (format, order, day, overlap) that UIs map to a translated message.
 */
final class InvalidSchedule extends InvalidArgumentException
{
    public const string FORMAT = 'format';

    public const string ORDER = 'order';

    public const string DAY = 'day';

    public const string OVERLAP = 'overlap';

    private function __construct(string $message, public readonly string $reason, public readonly ?int $day = null)
    {
        parent::__construct($message);
    }

    public static function format(string $value): self
    {
        return new self("Invalid local time [{$value}]: expected HH:MM between 00:00 and 23:59.", self::FORMAT);
    }

    public static function order(string $start, string $end): self
    {
        return new self("Time range end [{$end}] must be after start [{$start}] (overnight ranges are not supported).", self::ORDER);
    }

    public static function day(int $day): self
    {
        return new self("Invalid ISO day of week [{$day}]: expected 1 (Monday) … 7 (Sunday).", self::DAY, $day);
    }

    public static function overlap(int $day, TimeRange $a, TimeRange $b): self
    {
        return new self("Overlapping ranges on day {$day}: {$a} and {$b}.", self::OVERLAP, $day);
    }
}
