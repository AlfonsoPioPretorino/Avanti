<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Actions\Staff\StaffDefaults;
use App\Enums\ShopRole;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin "assign owner" (Filament shops resource). The user must have a verified email and not be
 * blocked. An existing membership (any role, active or not) is promoted to an active owner; otherwise
 * a new owner membership is created with display_name = full name and `is_bookable = false` (an
 * owner assigned by support is not necessarily someone customers book; the owner can turn it on).
 * Other owners are kept. Audited by the caller.
 */
final class AssignShopOwner
{
    /**
     * @return array{member: ShopMember, created: bool, previous: array{role: string, is_active: bool}|null}
     *
     * @throws ValidationException
     */
    public function handle(Shop $shop, User $user): array
    {
        if ($user->email_verified_at === null) {
            throw ValidationException::withMessages(['user_id' => __('admin.shops.assign_owner.not_verified')]);
        }

        if ($user->isBlocked()) {
            throw ValidationException::withMessages(['user_id' => __('admin.shops.assign_owner.blocked')]);
        }

        return DB::transaction(function () use ($shop, $user): array {
            /** @var ShopMember|null $member */
            $member = $shop->members()->where('user_id', $user->id)->lockForUpdate()->first();

            if ($member !== null) {
                $previous = ['role' => $member->role->value, 'is_active' => $member->is_active];

                $member->forceFill([
                    'role' => ShopRole::Owner,
                    'is_active' => true,
                    'permissions' => [],
                    'invitation_token' => null,
                    'invitation_accepted_at' => $member->getAttribute('invitation_accepted_at') ?? now(),
                ])->save();

                return ['member' => $member, 'created' => false, 'previous' => $previous];
            }

            $member = new ShopMember([
                'display_name' => mb_substr(trim($user->full_name) !== '' ? trim($user->full_name) : $user->email, 0, 100),
                'permissions' => [],
                'calendar_color' => StaffDefaults::nextCalendarColor($shop),
                'is_bookable' => false,
                'is_active' => true,
                'sort_order' => StaffDefaults::nextSortOrder($shop),
            ]);
            $member->forceFill([
                'shop_id' => $shop->id,
                'user_id' => $user->id,
                'role' => ShopRole::Owner,
                'invitation_accepted_at' => now(),
            ])->save();

            return ['member' => $member, 'created' => true, 'previous' => null];
        });
    }
}
