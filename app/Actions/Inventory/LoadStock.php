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
 * Goods received: adds `quantity` units (`load` movement). The unit cost defaults to the product cost
 * and is stored on the movement only (the product cost is edited on the product form).
 *
 * Input keys (error keys): quantity, unit_cost (euros as typed, optional), note (optional, ≤ 255).
 */
final class LoadStock
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function handle(Product $product, array $input, ?User $actor = null): StockMovement
    {
        $input['unit_cost'] = is_string($input['unit_cost'] ?? null) && trim($input['unit_cost']) !== '' ? trim($input['unit_cost']) : null;
        $input['note'] = is_string($input['note'] ?? null) && trim($input['note']) !== '' ? trim($input['note']) : null;

        $validator = Validator::make($input, [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.ProductInput::MAX_QUANTITY],
            'unit_cost' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], [
            'quantity' => __('inventory.fields.quantity'),
            'unit_cost' => __('inventory.fields.unit_cost'),
            'note' => __('inventory.fields.note'),
        ]);

        $unitCost = $product->cost_cents;
        $validator->after(function ($validator) use ($input, &$unitCost): void {
            if (is_string($input['unit_cost'])) {
                $unitCost = ProductInput::parseMoney($validator, 'unit_cost', $input['unit_cost']);
            }
        });

        $validated = $validator->validate();

        return DB::transaction(fn (): StockMovement => $this->ledger->record(
            $this->ledger->lock($product->id),
            StockMovementType::Load,
            (int) $validated['quantity'],
            ['unit_cost_cents' => $unitCost, 'note' => $validated['note'] ?? null, 'user_id' => $actor?->id],
        ));
    }
}
