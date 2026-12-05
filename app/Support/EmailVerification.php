<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * `AVANTI_SKIP_EMAIL_VERIFICATION=true`: while no e-mail service is set up, accounts do not have to click
 * the verification link. New accounts are created verified (so no verification e-mail goes out), an e-mail
 * change keeps the account verified, and an account still waiting is verified at its next login.
 *
 * Never in production: there the setting is ignored, because a verified address is what proves the person
 * owns it (bookings, ratings and staff invitations rely on it).
 */
final class EmailVerification
{
    private function __construct() {}

    public static function skipped(): bool
    {
        return (bool) config('avanti.skip_email_verification') && ! app()->isProduction();
    }

    /** Marks the account verified when the check is skipped; true when it did. */
    public static function skipFor(User $user): bool
    {
        if (! self::skipped() || $user->hasVerifiedEmail()) {
            return false;
        }

        $user->forceFill(['email_verified_at' => CarbonImmutable::now()])->save();

        return true;
    }
}
