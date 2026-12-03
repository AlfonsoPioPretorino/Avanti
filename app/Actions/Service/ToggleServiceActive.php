<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\Service;

final class ToggleServiceActive
{
    public function handle(Service $service, ?bool $active = null): Service
    {
        $service->is_active = $active ?? ! $service->is_active;
        $service->save();

        return $service;
    }
}
