<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\FeedbackReport;
use App\Models\User;

/**
 * Pilot feedback reports (docs/10-PILOT-FEEDBACK.md §7): only active (not blocked) Super Admins see,
 * triage and delete them. Shops never see reports, not even the ones sent from their pages.
 */
class FeedbackReportPolicy
{
    public function viewAny(User $user): bool
    {
        return self::isActiveSuperAdmin($user);
    }

    public function view(User $user, FeedbackReport $report): bool
    {
        return self::isActiveSuperAdmin($user);
    }

    public function update(User $user, FeedbackReport $report): bool
    {
        return self::isActiveSuperAdmin($user);
    }

    public function delete(User $user, FeedbackReport $report): bool
    {
        return self::isActiveSuperAdmin($user);
    }

    private static function isActiveSuperAdmin(User $user): bool
    {
        return $user->is_super_admin && ! $user->isBlocked();
    }
}
