<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use Carbon\CarbonImmutable;

/**
 * A bookable start time (UTC). `startsAt`/`endsAt` = service time; `blocked*` include buffers.
 * `staffIds` = members who can take it, in assignment preference order for "anyone".
 */
final readonly class Slot
{
    /**
     * @param  list<int>  $staffIds
     */
    public function __construct(
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public CarbonImmutable $blockedStartsAt,
        public CarbonImmutable $blockedEndsAt,
        public array $staffIds,
    ) {}
}
