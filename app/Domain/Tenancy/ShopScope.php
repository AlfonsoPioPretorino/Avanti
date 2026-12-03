<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts tenant-owned queries to the CurrentShop, when one is set. Outside a shop context
 * (public pages, admin, jobs) it is a no-op: those callers must scope by shop explicitly.
 *
 * @implements Scope<Model>
 */
final class ShopScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $shopId = app(CurrentShop::class)->id();

        if ($shopId !== null) {
            $builder->where($model->qualifyColumn('shop_id'), $shopId);
        }
    }
}
