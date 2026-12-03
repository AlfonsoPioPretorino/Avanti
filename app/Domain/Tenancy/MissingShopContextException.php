<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use LogicException;

/**
 * Thrown when a tenant-owned model would be written without (or outside of) a shop.
 */
final class MissingShopContextException extends LogicException
{
    public static function forModel(string $model): self
    {
        return new self("Cannot create [{$model}] without a shop_id: set one explicitly or set the CurrentShop.");
    }

    public static function mismatch(string $model, int $shopId, int $currentShopId): self
    {
        return new self("Cannot create [{$model}] for shop #{$shopId} while the current shop is #{$currentShopId}.");
    }
}
