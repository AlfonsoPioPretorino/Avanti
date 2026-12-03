<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Domain\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Super Admin lifts a block (audited as `user.unblocked`). A no-op for accounts that are not blocked
 * or were deleted in the meantime.
 */
final class UnblockUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return bool false when there was nothing to do
     */
    public function handle(User $user): bool
    {
        $unblocked = DB::transaction(function () use ($user): bool {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($locked === null || ! $locked->isBlocked()) {
                return false;
            }

            $locked->forceFill(['blocked_at' => null])->save();
            $this->audit->log('user.unblocked', $locked);

            return true;
        });

        $user->refresh();

        return $unblocked;
    }
}
