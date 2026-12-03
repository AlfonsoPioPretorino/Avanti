<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ShopMember;
use App\Models\TimeOff;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Time off belongs to a member: the owner manages everyone's; a staff member may only view their
 * own. Usage: Gate::authorize('viewAny', [TimeOff::class, $member]).
 */
class TimeOffPolicy
{
    use ResolvesShopMembership;

    public function viewAny(User $user, ShopMember $member): bool
    {
        $membership = $this->membership($user, $member->shop_id);

        return $membership !== null && ($membership->isOwner() || $membership->is($member));
    }

    public function create(User $user, ShopMember $member): bool
    {
        return $this->isOwner($user, $member->shop_id);
    }

    public function delete(User $user, TimeOff $timeOff): bool
    {
        return $this->isOwner($user, $timeOff->shop_id);
    }
}
