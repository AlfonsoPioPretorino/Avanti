<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The only writer of `products.stock_quantity` and `stock_movements`.
 *
 * Invariants (tested in tests/Feature/Inventory/StockLedgerTest.php):
 * - stock_quantity = SUM(stock_movements.quantity) of the product, always;
 * - stock never below zero (the column is unsigned too): a movement that would make it negative is
 *   refused with InsufficientStock, nothing is written;
 * - each movement stores `stock_after`, the stock right after it.
 *
 * Concurrency: callers lock the product row first ({@see lock()}, SELECT … FOR UPDATE inside a
 * transaction), so two sales of the last unit are serialised: the second one sees the new stock and fails.
 * When several products are locked in one transaction they are locked in ascending id order (no deadlocks).
 */
final class StockLedger
{
    /**
     * Re-read and lock the product row. Must run inside a DB transaction.
     */
    public function lock(int $productId): Product
    {
        $this->assertInTransaction();

        return Product::query()->withoutGlobalScopes()->withTrashed()->lockForUpdate()->findOrFail($productId);
    }

    /**
     * Lock several products in ascending id order (deadlock-safe), keyed by id.
     *
     * @param  list<int>  $productIds
     * @return array<int, Product>
     */
    public function lockMany(array $productIds): array
    {
        $this->assertInTransaction();

        $ids = array_values(array_unique($productIds));
        sort($ids);

        return Product::query()->withoutGlobalScopes()->withTrashed()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id')
            ->all();
    }

    /**
     * Append a movement of $delta units to a product locked with lock()/lockMany() in the current transaction.
     *
     * @param  array{unit_cost_cents?: int|null, sale_item_id?: int|null, note?: string|null, user_id?: int|null}  $details
     *
     * @throws InsufficientStock
     */
    public function record(Product $lockedProduct, StockMovementType $type, int $delta, array $details = []): StockMovement
    {
        $this->assertInTransaction();

        if ($delta === 0) {
            throw new LogicException('A stock movement must change the stock.');
        }

        $stockAfter = $lockedProduct->stock_quantity + $delta;

        if ($stockAfter < 0) {
            throw new InsufficientStock($lockedProduct, $lockedProduct->stock_quantity, -$delta);
        }

        $lockedProduct->forceFill(['stock_quantity' => $stockAfter])->saveQuietly();

        $movement = new StockMovement;
        $movement->forceFill([
            'shop_id' => $lockedProduct->shop_id,
            'product_id' => $lockedProduct->id,
            'type' => $type,
            'quantity' => $delta,
            'stock_after' => $stockAfter,
            'unit_cost_cents' => $details['unit_cost_cents'] ?? null,
            'sale_item_id' => $details['sale_item_id'] ?? null,
            'note' => $details['note'] ?? null,
            'created_by_user_id' => $details['user_id'] ?? null,
            'created_at' => CarbonImmutable::now(),
        ])->save();

        return $movement;
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Stock changes must run inside a database transaction.');
        }
    }
}
