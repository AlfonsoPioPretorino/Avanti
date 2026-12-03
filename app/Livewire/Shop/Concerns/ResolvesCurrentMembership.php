<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Concerns;

use App\Domain\Tenancy\Impersonation;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;

/**
 * The authenticated user's active membership in the component's shop (or the virtual owner membership
 * of an impersonating Super Admin), resolved like the policies do. Use it to filter rows, e.g.
 * Appointment::query()->visibleTo($this->currentMembership()). Aborts with 404 when there is none.
 *
 * @property Shop $shop
 */
trait ResolvesCurrentMembership
{
    protected function currentMembership(): ShopMember
    {
        $user = auth()->user();

        $membership = $user instanceof User && ! $user->isBlocked()
            ? (app(Impersonation::class)->membershipFor($user, $this->shop) ?? $user->membershipFor($this->shop))
            : null;

        abort_if($membership === null, 404);

        return $membership;
    }
}
