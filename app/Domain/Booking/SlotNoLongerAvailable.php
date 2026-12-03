<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use RuntimeException;

/**
 * The requested slot cannot be booked (any more): taken concurrently, outside hours, closed, time off,
 * lead time / horizon, or no eligible staff. `conflicts` explains why when known.
 */
final class SlotNoLongerAvailable extends RuntimeException
{
    /**
     * @param  list<AvailabilityConflict>  $conflicts
     */
    public function __construct(public readonly array $conflicts = [], string $message = 'The requested slot is no longer available.')
    {
        parent::__construct($message);
    }
}
