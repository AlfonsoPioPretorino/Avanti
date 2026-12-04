<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Product;

/**
 * Archives a product (soft delete): it disappears from the list and from new sales, while past sale
 * lines and stock movements keep referencing it. SKU and barcode are cleared so they can be reused
 * (sale lines keep their own SKU snapshot).
 */
final class DeleteProduct
{
    public function handle(Product $product): void
    {
        $product->forceFill(['sku' => null, 'barcode' => null, 'is_active' => false])->save();
        $product->delete();
    }
}
