<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Enums\ShopRole;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Shop memberships of a User. A user's own memberships are user-scoped, not tenant data, so the
 * ShopScope is removed here (otherwise a shop switcher inside /gestione would only see one shop).
 */
trait HasShopMemberships
{
    /**
     * @return HasMany<ShopMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(ShopMember::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * Shops where the user has an active membership.
     *
     * @return BelongsToMany<Shop, $this>
     */
    public function shops(): BelongsToMany
    {
        return $this->belongsToMany(Shop::class, 'shop_members')
            ->withPivot(['id', 'role', 'is_active'])
            ->wherePivot('is_active', true)
            ->withTimestamps();
    }

    /**
     * The user's active membership in the given shop, if any.
     */
    public function membershipFor(Shop|int $shop): ?ShopMember
    {
        $shopId = $shop instanceof Shop ? $shop->getKey() : $shop;

        // Not memoised: memberships can change within a request (e.g. owner removes a member).
        return $this->memberships()
            ->where('shop_id', $shopId)
            ->where('is_active', true)
            ->first();
    }

    public function isMemberOf(Shop|int $shop): bool
    {
        return $this->membershipFor($shop) !== null;
    }

    public function isOwnerOf(Shop|int $shop): bool
    {
        return $this->membershipFor($shop)?->role === ShopRole::Owner;
    }
}
