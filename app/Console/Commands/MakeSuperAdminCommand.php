<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Promotes (or with --revoke demotes) an existing, verified user to Super Admin. `is_super_admin` is not
 * fillable, so this command and the admin panel are the only ways to set it. Every change is audited.
 */
#[Signature('avanti:make-super-admin {email : Email of an existing, verified user} {--revoke : Remove Super Admin rights instead}')]
#[Description('Grant (or revoke with --revoke) Super Admin access to the /admin panel')]
class MakeSuperAdminCommand extends Command
{
    public function handle(AuditLogger $audit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $revoke = (bool) $this->option('revoke');

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error(__('admin.command.user_not_found', ['email' => $email]));

            return self::FAILURE;
        }

        if (! $revoke && $user->email_verified_at === null) {
            $this->components->error(__('admin.command.user_not_verified', ['email' => $email]));

            return self::FAILURE;
        }

        if ($user->is_super_admin === ! $revoke) {
            $this->components->info(__($revoke ? 'admin.command.already_not_super_admin' : 'admin.command.already_super_admin', ['email' => $email]));

            return self::SUCCESS;
        }

        $user->forceFill(['is_super_admin' => ! $revoke])->save();

        $audit->log(
            $revoke ? 'user.super_admin_revoked' : 'user.super_admin_granted',
            $user,
            AuditLogger::diff($user),
        );

        $this->components->info(__($revoke ? 'admin.command.revoked' : 'admin.command.granted', ['email' => $email]));

        return self::SUCCESS;
    }
}
