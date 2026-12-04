<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Domain\Inventory\StockLedger;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a product. An initial stock is booked as a first `load` movement (at the product cost), so
 * the ledger explains the whole stock from day one.
 */
final class CreateProduct
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $input  see ProductInput
     *
     * @throws ValidationException
     */
    public function handle(Shop $shop, array $input, ?User $actor = null): Product
    {
        $data = ProductInput::validate($shop, $input);

        return DB::transaction(function () use ($shop, $data, $actor): Product {
            $product = new Product($data['attributes']);
            $product->shop_id = $shop->id;
            $product->save();

            if ($data['initial_stock'] > 0) {
                $this->ledger->record($this->ledger->lock($product->id), StockMovementType::Load, $data['initial_stock'], [
                    'unit_cost_cents' => $product->cost_cents,
                    'user_id' => $actor?->id,
                ]);
            }

            return $product->refresh();
        });
    }
}
