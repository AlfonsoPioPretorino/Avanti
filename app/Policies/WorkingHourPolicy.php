<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ShopMember;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Working hours belong to a member: the owner manages everyone's; a staff member may only view
 * their own. Usage: Gate::authorize('view', [WorkingHour::class, $member]).
 */
class WorkingHourPolicy
{
    use ResolvesShopMembership;

    public function view(User $user, ShopMember $member): bool
    {
        $membership = $this->membership($user, $member->shop_id);

        return $membership !== null && ($membership->isOwner() || $membership->is($member));
    }

    public function manage(User $user, ShopMember $member): bool
    {
        return $this->isOwner($user, $member->shop_id);
    }
}
