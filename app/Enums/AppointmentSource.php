<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who created the appointment: the customer online, or the shop (manual booking).
 */
enum AppointmentSource: string
{
    case Online = 'online';
    case Manual = 'manual';

    public function label(): string
    {
        return __('enums.appointment_source.'.$this->value);
    }
}
