<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Models\Product;
use RuntimeException;

/**
 * A movement would take a product's stock below zero (e.g. selling more than is in stock).
 */
final class InsufficientStock extends RuntimeException
{
    public function __construct(public readonly Product $product, public readonly int $available, public readonly int $requested)
    {
        parent::__construct("Insufficient stock for product {$product->id}: {$available} available, {$requested} requested.");
    }
}
