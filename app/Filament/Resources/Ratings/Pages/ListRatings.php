<?php

declare(strict_types=1);

namespace App\Filament\Resources\Ratings\Pages;

use App\Filament\Resources\Ratings\RatingResource;
use Filament\Resources\Pages\ListRecords;

/** No create action: ratings come from verified customers only. */
class ListRatings extends ListRecords
{
    protected static string $resource = RatingResource::class;
}
