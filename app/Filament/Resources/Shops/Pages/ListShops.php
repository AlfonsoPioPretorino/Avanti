<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shops\Pages;

use App\Filament\Resources\Shops\ShopResource;
use Filament\Resources\Pages\ListRecords;

/**
 * No create action: shops are created by their owners through onboarding.
 */
class ListShops extends ListRecords
{
    protected static string $resource = ShopResource::class;
}
