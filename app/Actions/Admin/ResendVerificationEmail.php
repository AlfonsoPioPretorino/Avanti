<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Domain\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin re-sends the email verification link (audited as `user.verification_resent`). Only for
 * unverified, non-deleted accounts; at most once every 10 minutes per user, whoever the admin is.
 */
final class ResendVerificationEmail
{
    public const int DECAY_SECONDS = 600;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $user): void
    {
        if ($user->trashed() || $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['user' => __('admin.users.resend_verification.already_verified')]);
        }

        $key = self::throttleKey($user);

        if (RateLimiter::tooManyAttempts($key, 1)) {
            throw ValidationException::withMessages(['user' => __('admin.users.resend_verification.throttled', [
                'minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60)),
            ])]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        $user->sendEmailVerificationNotification();
        $this->audit->log('user.verification_resent', $user);
    }

    public static function throttleKey(User $user): string
    {
        return 'admin-resend-verification:'.$user->getKey();
    }
}
