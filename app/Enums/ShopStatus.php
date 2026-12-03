<?php

declare(strict_types=1);

namespace App\Enums;

enum ShopStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return __('enums.shop_status.'.$this->value);
    }
}
