<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\Service;

/**
 * Soft delete: appointments keep referencing the service (and their own snapshot). Staff
 * assignments are kept so a restore brings the service back as it was.
 */
final class DeleteService
{
    public function handle(Service $service): void
    {
        $service->delete();
    }
}
