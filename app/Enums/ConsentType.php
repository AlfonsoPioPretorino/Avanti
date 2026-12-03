<?php

declare(strict_types=1);

namespace App\Enums;

enum ConsentType: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';
    case Marketing = 'marketing';

    public function label(): string
    {
        return __('enums.consent_type.'.$this->value);
    }
}
