<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Domain\Inventory\StockLedger;
use App\Enums\StockMovementType;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A customer brings back `quantity` units of a sale line: the stock goes back up with a `return`
 * movement linked to the line, and the line's `returned_quantity` grows (never above the quantity sold).
 * The sale total is not changed (returned amounts are derived from the lines). Archived products can
 * still be returned. Lock order: sale line → product.
 *
 * Input keys (error keys): quantity, note (optional, ≤ 255).
 */
final class ReturnSaleItem
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function handle(SaleItem $item, array $input, ?User $actor = null): StockMovement
    {
        $input['note'] = is_string($input['note'] ?? null) && trim($input['note']) !== '' ? trim($input['note']) : null;

        $validated = Validator::make($input, [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.RecordSale::MAX_LINE_QUANTITY],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], [
            'quantity' => __('inventory.fields.quantity'),
            'note' => __('inventory.fields.note'),
        ])->validate();

        $quantity = (int) $validated['quantity'];

        return DB::transaction(function () use ($item, $quantity, $validated, $actor): StockMovement {
            $locked = SaleItem::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($item->id);

            if ($quantity > $locked->returnableQuantity()) {
                throw ValidationException::withMessages([
                    'quantity' => trans_choice('inventory.validation.return_max', $locked->returnableQuantity(), [
                        'count' => $locked->returnableQuantity(),
                    ]),
                ]);
            }

            $locked->forceFill(['returned_quantity' => $locked->returned_quantity + $quantity])->save();

            return $this->ledger->record($this->ledger->lock($locked->product_id), StockMovementType::Return, $quantity, [
                'sale_item_id' => $locked->id,
                'note' => $validated['note'] ?? null,
                'user_id' => $actor?->id,
            ]);
        });
    }
}
