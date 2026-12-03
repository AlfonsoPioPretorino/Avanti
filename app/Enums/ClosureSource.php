<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a closure comes from: entered by the shop, or an accepted Italian public holiday suggestion.
 */
enum ClosureSource: string
{
    case Manual = 'manual';
    case Holiday = 'holiday';

    public function label(): string
    {
        return __('enums.closure_source.'.$this->value);
    }
}
