<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who an appointment notification is written for: the customer ("tu") or the shop (owners and the
 * assigned staff member, neutral tone). See docs/01-PRODUCT-SPEC.md §4.8.
 */
enum NotificationAudience: string
{
    case Customer = 'customer';
    case Shop = 'shop';

    public function label(): string
    {
        return __('enums.notification_audience.'.$this->value);
    }
}
