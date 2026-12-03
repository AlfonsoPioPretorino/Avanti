<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Issues a new token (the previous link stops working) and re-sends the e-mail, at most once per
 * minute per member.
 */
final class ResendStaffInvitation
{
    public const int COOLDOWN_SECONDS = 60;

    /**
     * @throws ValidationException
     */
    public function handle(ShopMember $member, User $inviter): void
    {
        if (! self::isPending($member)) {
            throw ValidationException::withMessages(['invitation' => __('staff.validation.not_pending')]);
        }

        $key = self::throttleKey($member);

        if (RateLimiter::tooManyAttempts($key, 1)) {
            throw ValidationException::withMessages([
                'invitation' => __('staff.validation.resend_throttled', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        $token = InvitationToken::generate();
        $member->forceFill(['invitation_token' => $token['hash']])->save();

        /** @var Shop $shop */
        $shop = $member->shop()->firstOrFail();

        InviteStaffMember::send($shop, $member, $inviter, $token['plain']);
    }

    /**
     * An invitation can be (re)sent while nobody has accepted it.
     */
    public static function isPending(ShopMember $member): bool
    {
        return $member->user_id === null
            && $member->getAttribute('invited_email') !== null
            && $member->getAttribute('invitation_accepted_at') === null;
    }

    public static function throttleKey(ShopMember $member): string
    {
        return 'staff-invitation-resend:'.$member->id;
    }
}
