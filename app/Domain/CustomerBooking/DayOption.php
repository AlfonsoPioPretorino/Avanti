<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

/** One day of the calendar strip (shop-local date). */
final readonly class DayOption
{
    public function __construct(
        public string $date,
        public string $weekday,
        public string $dayMonth,
        public string $longDate,
        public bool $available,
    ) {}
}
