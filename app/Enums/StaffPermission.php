<?php

declare(strict_types=1);

namespace App\Enums;

enum StaffPermission: string
{
    case ViewAllCalendars = 'view_all_calendars';
    case ManageAllAppointments = 'manage_all_appointments';
    case ManageCustomers = 'manage_customers';
    case ManageServices = 'manage_services';

    public function label(): string
    {
        return __('enums.staff_permission.'.$this->value);
    }

    /**
     * Permissions granted to a newly added staff member (docs/01-PRODUCT-SPEC.md §2.1).
     *
     * @return list<self>
     */
    public static function defaults(): array
    {
        return [self::ManageCustomers];
    }
}
