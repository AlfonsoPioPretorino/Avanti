<?php

declare(strict_types=1);

namespace App\Domain\Geo;

use Illuminate\Support\Facades\RateLimiter;

/**
 * App-wide "at most N requests per second" gate for an external service, shared by every PHP process
 * through the cache store (database in production). Waits a little for a free slot, then gives up.
 */
class RequestThrottle
{
    public function acquire(string $key, int $perSecond = 1, int $maxWaitMs = 1500): bool
    {
        $deadline = hrtime(true) + $maxWaitMs * 1_000_000;

        do {
            if (RateLimiter::attempt($key, $perSecond, static fn (): bool => true, 1)) {
                return true;
            }

            usleep(200_000);
        } while (hrtime(true) < $deadline);

        return false;
    }
}
