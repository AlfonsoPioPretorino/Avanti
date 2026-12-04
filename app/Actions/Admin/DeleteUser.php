<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Account\DeleteAccount;
use App\Domain\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * GDPR deletion requested through the Super Admin (docs/01-PRODUCT-SPEC.md §4.9, §4.10): the same
 * anonymisation as the customer's own deletion (DeleteAccount, which also refuses last owners and
 * writes `account.deleted` with counts), plus a `user.deleted` audit row marking it as an admin action.
 * Refused on yourself and on the last active Super Admin. Ids only in the audit trail.
 */
final class DeleteUser
{
    public function __construct(
        private readonly DeleteAccount $deleteAccount,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return bool false when the account was already deleted
     *
     * @throws ValidationException
     */
    public function handle(User $user, ?User $actor): bool
    {
        return DB::transaction(function () use ($user, $actor): bool {
            $locked = User::query()->withTrashed()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->trashed()) {
                return false;
            }

            UserAccountGuard::assertNotSelfOrLastSuperAdmin($locked, $actor, 'admin.users.delete');

            // Nested transaction (savepoint): a refusal for last owners rolls everything back.
            if (! $this->deleteAccount->handle($user)) {
                return false;
            }

            $this->audit->log('user.deleted', $user);

            return true;
        });
    }
}
