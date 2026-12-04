<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\ListRecords;

/**
 * No create action: accounts are created by registration.
 */
class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;
}
