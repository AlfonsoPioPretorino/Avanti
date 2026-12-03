<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\Service;

/**
 * Replaces the staff who perform a service. Callers must have validated the ids against the
 * service's shop (ServiceInput does); the pivot always gets the service's own shop_id.
 */
final class SyncServiceStaff
{
    /**
     * @param  list<int>  $memberIds
     */
    public function handle(Service $service, array $memberIds): void
    {
        $service->staff()->sync(
            collect($memberIds)->mapWithKeys(fn (int $id): array => [$id => ['shop_id' => $service->shop_id]])->all()
        );
    }
}
