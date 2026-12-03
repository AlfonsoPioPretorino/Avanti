<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use Carbon\CarbonImmutable;

/**
 * An active (pending/confirmed) appointment as the engine sees it: who, when it starts, what it blocks.
 */
final readonly class BusyAppointment
{
    public function __construct(
        public int $id,
        public int $memberId,
        public CarbonImmutable $startsAt,
        public Interval $blocked,
    ) {}
}
