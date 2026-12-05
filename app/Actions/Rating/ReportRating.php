<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Domain\Ratings\RatingRules;
use App\Enums\RatingReportReason;
use App\Models\RatingReport;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * "Segnala" (docs/09-RATINGS.md §6): any logged-in user (owners included) reports a published rating once,
 * with a reason and an optional note (≤ 255). At most RatingRules::REPORTS_PER_DAY reports per user per day.
 * A report never hides the rating by itself: the Super Admin decides (HideRating / ResolveRatingReports).
 */
final class ReportRating
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $reporter, ShopRating $rating, mixed $reason, mixed $note): RatingReport
    {
        Gate::forUser($reporter)->authorize('report', $rating);

        $reason = is_string($reason) ? RatingReportReason::tryFrom($reason) : null;
        $note = is_string($note) ? trim((string) preg_replace('/\s+/u', ' ', $note)) : '';

        if ($reason === null) {
            throw ValidationException::withMessages(['reason' => __('ratings.errors.report_reason')]);
        }

        if (mb_strlen($note) > RatingRules::REPORT_NOTE_MAX) {
            throw ValidationException::withMessages(['note' => __('ratings.errors.report_note_max', ['max' => RatingRules::REPORT_NOTE_MAX])]);
        }

        if (RatingReport::query()->where('shop_rating_id', $rating->id)->where('reporter_user_id', $reporter->id)->exists()) {
            throw ValidationException::withMessages(['reason' => __('ratings.errors.already_reported')]);
        }

        $limiter = 'rating-report:'.$reporter->id;

        if (RateLimiter::tooManyAttempts($limiter, RatingRules::REPORTS_PER_DAY)) {
            throw ValidationException::withMessages(['reason' => __('ratings.errors.too_many_reports')]);
        }

        try {
            $report = (new RatingReport)->forceFill([
                'shop_rating_id' => $rating->id,
                'reporter_user_id' => $reporter->id,
                'reason' => $reason,
                'note' => $note === '' ? null : $note,
            ]);
            $report->save();
        } catch (UniqueConstraintViolationException) {
            // Double click: the first request filed it.
            throw ValidationException::withMessages(['reason' => __('ratings.errors.already_reported')]);
        }

        RateLimiter::hit($limiter, 86400);

        return $report;
    }
}
