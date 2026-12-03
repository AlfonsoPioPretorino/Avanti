<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Actions\UserActions;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\ViewRecord;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return UserActions::all();
    }

    /**
     * Memberships (with their shop, deleted shops included), consents (newest first) and the number
     * of customer profiles for the infolist.
     */
    protected function resolveRecord(int|string $key): User
    {
        /** @var User $user */
        $user = parent::resolveRecord($key);

        return $user
            ->load([
                'memberships' => fn ($query) => $query->orderByDesc('is_active')->orderBy('id'),
                'memberships.shop' => fn ($query) => $query->withTrashed(),
                'consents' => fn ($query) => $query->latest('created_at')->latest('id'),
            ])
            ->loadCount('customerProfiles');
    }
}
