<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Domain\Tenancy\ShopScope;
use App\Enums\ShopRole;
use App\Models\ShopMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Remove" a member: memberships are never deleted (appointments keep their staff), they are
 * deactivated and any pending invitation link is revoked. The last active owner is protected.
 */
final class DeactivateStaffMember
{
    /**
     * @throws ValidationException
     */
    public function handle(ShopMember $member): void
    {
        DB::transaction(function () use ($member): void {
            ShopMember::query()->withoutGlobalScope(ShopScope::class)
                ->where('shop_id', $member->shop_id)->where('role', ShopRole::Owner->value)
                ->lockForUpdate()->get();

            $member->refresh();

            if ($member->isLastOwner()) {
                throw ValidationException::withMessages(['member' => __('staff.validation.last_owner')]);
            }

            $member->forceFill([
                'is_active' => false,
                'invitation_token' => null,
            ])->save();
        });
    }
}
