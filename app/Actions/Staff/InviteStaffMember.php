<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\ShopRole;
use App\Enums\StaffPermission;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates a pending membership (no user yet, inactive until accepted) and e-mails a signed link.
 */
final class InviteStaffMember
{
    /** New invitations per shop per hour (protects the mail queue from abuse). */
    public const int MAX_PER_HOUR = 20;

    /**
     * @param  array<string, mixed>  $input  keys: email, display_name
     *
     * @throws ValidationException
     */
    public function handle(Shop $shop, User $inviter, array $input): ShopMember
    {
        $validated = Validator::make($input, [
            'email' => ['required', 'string', 'email', 'max:255'],
            'display_name' => ['required', 'string', 'max:100'],
        ], [], [
            'email' => __('staff.fields.email'),
            'display_name' => __('staff.fields.display_name'),
        ])->validate();

        $email = Str::lower(trim((string) $validated['email']));

        $this->ensureNotAlreadyInShop($shop, $email);

        $limiterKey = 'staff-invitations:'.$shop->id;

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages(['email' => __('staff.validation.invite_throttled')]);
        }

        RateLimiter::hit($limiterKey, 3600);

        $token = InvitationToken::generate();

        $member = new ShopMember([
            'display_name' => trim((string) $validated['display_name']),
            'permissions' => StaffPermission::defaults(),
            'calendar_color' => StaffDefaults::nextCalendarColor($shop),
            'is_bookable' => true,
            'is_active' => false,
            'sort_order' => StaffDefaults::nextSortOrder($shop),
        ]);
        $member->forceFill([
            'shop_id' => $shop->id,
            'user_id' => null,
            'role' => ShopRole::Staff,
            'invited_email' => $email,
            'invitation_token' => $token['hash'],
        ])->save();

        self::send($shop, $member, $inviter, $token['plain']);

        return $member;
    }

    /**
     * Sends the invitation e-mail and starts the resend cooldown.
     */
    public static function send(Shop $shop, ShopMember $member, User $inviter, string $plainToken): void
    {
        Notification::route('mail', (string) $member->getAttribute('invited_email'))
            ->notify(new StaffInvitation($shop, $member, $inviter->full_name, $plainToken));

        RateLimiter::hit(ResendStaffInvitation::throttleKey($member), ResendStaffInvitation::COOLDOWN_SECONDS);
    }

    /**
     * @throws ValidationException
     */
    private function ensureNotAlreadyInShop(Shop $shop, string $email): void
    {
        $existing = $shop->members()
            ->whereHas('user', fn ($q) => $q->whereRaw('LOWER(email) = ?', [$email]))
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'email' => $existing->is_active ? __('staff.validation.already_member') : __('staff.validation.inactive_member'),
            ]);
        }

        $pending = $shop->members()
            ->whereNull('user_id')
            ->whereNotNull('invitation_token')
            ->whereRaw('LOWER(invited_email) = ?', [$email])
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages(['email' => __('staff.validation.already_invited')]);
        }
    }
}
