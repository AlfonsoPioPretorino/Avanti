<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a product sale was paid, as a plain label (no payment processing in Avanti).
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Other = 'other';

    public function label(): string
    {
        return __('inventory.enums.payment_method.'.$this->value);
    }
}
