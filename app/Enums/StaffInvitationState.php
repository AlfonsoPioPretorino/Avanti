<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What the invitation page can do for the current visitor (see AcceptStaffInvitation::state()).
 */
enum StaffInvitationState: string
{
    /** Unknown member, wrong/old token, already accepted or revoked. */
    case Invalid = 'invalid';
    case Guest = 'guest';
    case Unverified = 'unverified';
    case EmailMismatch = 'email_mismatch';
    case AlreadyMember = 'already_member';
    case Ready = 'ready';

    public function label(): string
    {
        return __('staff.invitation.state.'.$this->value);
    }
}
