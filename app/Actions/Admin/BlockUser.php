<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Domain\Audit\AuditLogger;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin blocks an account (audited as `user.blocked`). Login is refused from now on
 * (FortifyServiceProvider) and open sessions, "remember me" included, end on the next request
 * (LogoutBlockedUser); an open impersonation ends as well. Refused on yourself, on deleted accounts
 * and on the last active Super Admin. Blocking an already blocked user is a no-op.
 */
final class BlockUser
{
    public const int REASON_MAX = 500;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return bool false when the user was already blocked
     *
     * @throws ValidationException
     */
    public function handle(User $user, ?User $actor, ?string $reason = null): bool
    {
        $blocked = DB::transaction(function () use ($user, $actor, $reason): bool {
            $locked = User::query()->withTrashed()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->trashed()) {
                throw ValidationException::withMessages(['user' => __('admin.users.block.deleted')]);
            }

            if ($locked->isBlocked()) {
                return false;
            }

            UserAccountGuard::assertNotSelfOrLastSuperAdmin($locked, $actor, 'admin.users.block');

            $locked->forceFill(['blocked_at' => CarbonImmutable::now()])->save();

            $reason = $reason === null ? '' : mb_substr(trim($reason), 0, self::REASON_MAX);

            $this->audit->log('user.blocked', $locked, array_filter([
                'reason' => $reason === '' ? null : $reason,
            ], fn (mixed $value): bool => $value !== null));

            return true;
        });

        $user->refresh();

        return $blocked;
    }
}
