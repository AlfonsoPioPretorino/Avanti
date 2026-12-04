<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Product;
use App\Models\Shop;
use Illuminate\Validation\ValidationException;

/**
 * Edits a product's details. The stock is not editable here: it changes only through movements
 * (LoadStock, AdjustStock, RecordSale, ReturnSaleItem). Past sale lines keep their snapshot.
 */
final class UpdateProduct
{
    /**
     * @param  array<string, mixed>  $input  see ProductInput (initial_stock is ignored)
     *
     * @throws ValidationException
     */
    public function handle(Product $product, array $input): Product
    {
        unset($input['initial_stock']);

        $shop = Shop::query()->withTrashed()->findOrFail($product->shop_id);
        $data = ProductInput::validate($shop, $input, $product);

        $product->fill($data['attributes'])->save();

        return $product;
    }
}
