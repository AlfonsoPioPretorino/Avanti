<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Kind of a stock ledger row (stock_movements.type). Signs: load and return add stock, sale removes it,
 * adjustment (a recount) may go either way.
 */
enum StockMovementType: string
{
    case Load = 'load';
    case Sale = 'sale';
    case Adjustment = 'adjustment';
    case Return = 'return';

    public function label(): string
    {
        return __('inventory.enums.stock_movement_type.'.$this->value);
    }
}
