<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Shared refusals for the Super Admin user actions (block, GDPR delete): never on yourself, never on
 * the last active (non-blocked, non-deleted) Super Admin. Call inside a transaction: the Super Admin
 * rows are locked so two admins acting on each other at the same time cannot both succeed.
 */
final class UserAccountGuard
{
    /**
     * @throws ValidationException
     */
    public static function assertNotSelfOrLastSuperAdmin(User $target, ?User $actor, string $messagePrefix): void
    {
        if ($actor !== null && $actor->is($target)) {
            throw ValidationException::withMessages(['user' => __($messagePrefix.'.self')]);
        }

        if (! $target->is_super_admin || $target->isBlocked()) {
            return;
        }

        $others = User::query()
            ->where('is_super_admin', true)
            ->whereNull('blocked_at')
            ->whereKeyNot($target->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($others->isEmpty()) {
            throw ValidationException::withMessages(['user' => __($messagePrefix.'.last_super_admin')]);
        }
    }
}
