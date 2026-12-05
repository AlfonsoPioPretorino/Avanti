<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Domain\Audit\AuditLogger;
use App\Domain\Ratings\RatingRules;
use App\Domain\Ratings\ShopRatingAggregate;
use App\Enums\RatingStatus;
use App\Models\ShopRating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin moderation (docs/09-RATINGS.md §6), shared by HideRating and RestoreRating: status change
 * with a required reason, every open report of the rating resolved, aggregate recalculated under the shop
 * row lock, audit log entry. No-op (false) when the rating already has the requested status.
 */
abstract class ModerateRating
{
    public function __construct(protected readonly AuditLogger $audit) {}

    abstract protected function target(): RatingStatus;

    abstract protected function auditAction(): string;

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $admin, ShopRating $rating, mixed $reason): bool
    {
        Gate::forUser($admin)->authorize('moderate', $rating);

        $reason = is_string($reason) ? trim($reason) : '';

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('ratings.errors.moderation_reason')]);
        }

        $reason = mb_substr($reason, 0, RatingRules::HIDE_REASON_MAX);
        $target = $this->target();

        $changed = DB::transaction(function () use ($admin, $rating, $reason, $target): bool {
            ShopRatingAggregate::lock($rating->shop_id);
            $locked = ShopRating::query()->withoutGlobalScopes()->whereKey($rating->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === $target) {
                return false;
            }

            $now = CarbonImmutable::now()->utc();
            $hidden = $target === RatingStatus::Hidden;

            $locked->forceFill([
                'status' => $target,
                'hidden_reason' => $hidden ? $reason : null,
                'hidden_by_user_id' => $hidden ? $admin->id : null,
                'hidden_at' => $hidden ? $now : null,
            ])->save();

            $resolved = ResolveRatingReports::resolveOpen($locked, $admin, $now);
            ShopRatingAggregate::recalculate($locked->shop_id);

            $this->audit->log($this->auditAction(), $locked, [
                'reason' => $reason,
                'shop_id' => $locked->shop_id,
                'resolved_reports' => $resolved,
            ]);

            return true;
        });

        $rating->refresh();

        return $changed;
    }
}
