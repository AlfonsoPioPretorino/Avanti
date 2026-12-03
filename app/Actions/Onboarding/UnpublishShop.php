<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Hides a shop from customers (search and public page). The status is kept: an active shop stays
 * active (existing appointments are unaffected), a suspended one stays suspended.
 */
final class UnpublishShop
{
    public function handle(User $user, Shop $shop): Shop
    {
        Gate::forUser($user)->authorize('update', $shop);

        $shop->forceFill(['is_published' => false])->save();

        return $shop;
    }
}
