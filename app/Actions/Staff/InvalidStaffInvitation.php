<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\StaffInvitationState;
use RuntimeException;

final class InvalidStaffInvitation extends RuntimeException
{
    public function __construct(public readonly StaffInvitationState $state)
    {
        parent::__construct("Staff invitation cannot be accepted: {$state->value}.");
    }
}
