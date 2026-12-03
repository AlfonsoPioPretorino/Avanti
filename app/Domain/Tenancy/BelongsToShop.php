<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Models\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For tenant-owned models (tables with `shop_id`), see docs/02-ARCHITECTURE.md §3.
 *
 * - Global ShopScope filtering by the CurrentShop when one is set.
 * - `shop_id` filled from the CurrentShop on create; creating without any shop throws, and so does
 *   creating a row for a different shop than the current one.
 *
 * The scope is a safety net only: policies must still compare `shop_id` with the user's membership.
 *
 * @mixin Model
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::addGlobalScope(new ShopScope);

        static::creating(function (Model $model): void {
            $currentShopId = app(CurrentShop::class)->id();
            $shopId = $model->getAttribute('shop_id');

            if ($shopId === null) {
                if ($currentShopId === null) {
                    throw MissingShopContextException::forModel($model::class);
                }

                $model->setAttribute('shop_id', $currentShopId);

                return;
            }

            if ($currentShopId !== null && (int) $shopId !== $currentShopId) {
                throw MissingShopContextException::mismatch($model::class, (int) $shopId, $currentShopId);
            }
        });
    }

    /**
     * @return BelongsTo<Shop, $this>
     */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function belongsToShop(Shop|int $shop): bool
    {
        $shopId = $shop instanceof Shop ? $shop->getKey() : $shop;

        return (int) $this->getAttribute('shop_id') === (int) $shopId;
    }
}
