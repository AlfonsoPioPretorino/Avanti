<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Domain\Inventory\StockLedger;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Recount: the owner types the quantity actually on the shelf and a reason (breakage, gift, counting
 * error…); the difference with the stock is booked as an `adjustment` movement. This is the only
 * explicit way to lower the stock without a sale, and it can never go below zero.
 *
 * Input keys (error keys): counted (0…99.999), note (required, ≤ 255).
 */
final class AdjustStock
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function handle(Product $product, array $input, ?User $actor = null): StockMovement
    {
        $input['note'] = is_string($input['note'] ?? null) ? trim($input['note']) : ($input['note'] ?? null);

        $validated = Validator::make($input, [
            'counted' => ['required', 'integer', 'min:0', 'max:'.ProductInput::MAX_QUANTITY],
            'note' => ['required', 'string', 'max:255'],
        ], [], [
            'counted' => __('inventory.fields.counted'),
            'note' => __('inventory.fields.reason'),
        ])->validate();

        return DB::transaction(function () use ($product, $validated, $actor): StockMovement {
            $locked = $this->ledger->lock($product->id);
            $delta = (int) $validated['counted'] - $locked->stock_quantity;

            if ($delta === 0) {
                throw ValidationException::withMessages([
                    'counted' => __('inventory.validation.same_stock', ['count' => $locked->stock_quantity]),
                ]);
            }

            return $this->ledger->record($locked, StockMovementType::Adjustment, $delta, [
                'note' => $validated['note'],
                'user_id' => $actor?->id,
            ]);
        });
    }
}
