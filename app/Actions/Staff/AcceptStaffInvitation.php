<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Domain\Tenancy\ShopScope;
use App\Enums\StaffInvitationState;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Links a pending invitation to the logged-in, verified user whose e-mail matches the invited one.
 * (The link signature/expiry is checked by the controller before this runs.)
 */
final class AcceptStaffInvitation
{
    /**
     * @throws InvalidStaffInvitation
     */
    public function handle(ShopMember $member, string $token, User $user): ShopMember
    {
        return DB::transaction(function () use ($member, $token, $user): ShopMember {
            /** @var ShopMember|null $locked */
            $locked = ShopMember::query()
                ->withoutGlobalScope(ShopScope::class)
                ->whereKey($member->getKey())
                ->lockForUpdate()
                ->first();

            $state = self::state($locked, $token, $user);

            if ($state !== StaffInvitationState::Ready || $locked === null) {
                throw new InvalidStaffInvitation($state);
            }

            $locked->forceFill([
                'user_id' => $user->id,
                'invitation_accepted_at' => now(),
                'invitation_token' => null,
                'is_active' => true,
            ])->save();

            return $locked;
        });
    }

    /**
     * Pure check of what the visitor can do with this invitation link.
     */
    public static function state(?ShopMember $member, ?string $token, ?User $user): StaffInvitationState
    {
        if ($member === null || $token === null || ! self::isOpen($member) || ! InvitationToken::matches($member, $token)) {
            return StaffInvitationState::Invalid;
        }

        if ($user === null) {
            return StaffInvitationState::Guest;
        }

        if (! $user->hasVerifiedEmail()) {
            return StaffInvitationState::Unverified;
        }

        if (Str::lower((string) $user->email) !== Str::lower((string) $member->getAttribute('invited_email'))) {
            return StaffInvitationState::EmailMismatch;
        }

        // Any membership row (active or not) blocks a second one: unique (shop_id, user_id).
        if ($user->memberships()->where('shop_id', $member->shop_id)->exists()) {
            return StaffInvitationState::AlreadyMember;
        }

        return StaffInvitationState::Ready;
    }

    private static function isOpen(ShopMember $member): bool
    {
        if ($member->user_id !== null || $member->getAttribute('invitation_token') === null) {
            return false;
        }

        // A soft-deleted shop makes every invitation invalid.
        return Shop::query()->whereKey($member->shop_id)->exists();
    }
}
