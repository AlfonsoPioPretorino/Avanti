<?php

declare(strict_types=1);

namespace App\Filament\Resources\Ratings\Pages;

use App\Filament\Resources\Ratings\Actions\RatingActions;
use App\Filament\Resources\Ratings\RatingResource;
use App\Models\ShopRating;
use Filament\Resources\Pages\ViewRecord;

class ViewRating extends ViewRecord
{
    protected static string $resource = RatingResource::class;

    protected function getHeaderActions(): array
    {
        return RatingActions::all();
    }

    protected function resolveRecord(int|string $key): ShopRating
    {
        /** @var ShopRating $rating */
        $rating = parent::resolveRecord($key);

        return $rating->load([
            'shop.category:id,name,is_health',
            'user',
            'hiddenBy',
            'replyBy',
            'reports' => fn ($query) => $query->latest('created_at')->with('reporter'),
        ]);
    }
}
