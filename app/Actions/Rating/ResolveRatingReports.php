<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Domain\Audit\AuditLogger;
use App\Models\RatingReport;
use App\Models\ShopRating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Super Admin dismisses the open reports of a rating and leaves it published (audited as
 * `rating.reports_dismissed`). Hiding or restoring resolves them too (ModerateRating).
 */
final class ResolveRatingReports
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return int reports resolved
     *
     * @throws AuthorizationException
     */
    public function handle(User $admin, ShopRating $rating): int
    {
        Gate::forUser($admin)->authorize('moderate', $rating);

        return DB::transaction(function () use ($admin, $rating): int {
            $resolved = self::resolveOpen($rating, $admin, CarbonImmutable::now()->utc());

            if ($resolved > 0) {
                $this->audit->log('rating.reports_dismissed', $rating, ['shop_id' => $rating->shop_id, 'resolved_reports' => $resolved]);
            }

            return $resolved;
        });
    }

    public static function resolveOpen(ShopRating $rating, User $admin, CarbonImmutable $now): int
    {
        return RatingReport::query()
            ->where('shop_rating_id', $rating->id)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => $now, 'resolved_by_user_id' => $admin->id]);
    }
}
