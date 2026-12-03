<?php

declare(strict_types=1);

namespace App\Enums;

enum ShopRole: string
{
    case Owner = 'owner';
    case Staff = 'staff';

    public function label(): string
    {
        return __('enums.shop_role.'.$this->value);
    }
}
