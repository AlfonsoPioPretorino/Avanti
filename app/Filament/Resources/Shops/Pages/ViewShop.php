<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shops\Pages;

use App\Filament\Resources\Shops\Actions\ShopActions;
use App\Filament\Resources\Shops\ShopResource;
use App\Models\Shop;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewShop extends ViewRecord
{
    protected static string $resource = ShopResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ShopActions::impersonate(),
            EditAction::make()->visible(fn (Shop $record): bool => ! $record->trashed()),
            ActionGroup::make([
                ShopActions::suspend(),
                ShopActions::reactivate(),
                ShopActions::assignOwner(),
                ShopActions::delete(),
                ShopActions::restore(),
            ]),
        ];
    }

    /**
     * Members (with their login email) for the infolist.
     */
    protected function resolveRecord(int|string $key): Shop
    {
        /** @var Shop $shop */
        $shop = parent::resolveRecord($key);

        return $shop->load(['category', 'members' => fn ($query) => $query->orderByRaw("role = 'owner' desc")->orderBy('sort_order')->orderBy('id'), 'members.user']);
    }
}
