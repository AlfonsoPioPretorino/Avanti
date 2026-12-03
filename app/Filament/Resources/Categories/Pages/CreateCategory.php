<?php

declare(strict_types=1);

namespace App\Filament\Resources\Categories\Pages;

use App\Domain\Audit\AuditLogger;
use App\Filament\Resources\Categories\CategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    protected function afterCreate(): void
    {
        app(AuditLogger::class)->log('category.created', $this->getRecord(), AuditLogger::snapshot($this->getRecord()));
    }
}
