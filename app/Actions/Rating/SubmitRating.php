<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Domain\Ratings\RatingEligibility;
use App\Domain\Ratings\RatingRules;
use App\Domain\Ratings\ShopRatingAggregate;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates the user's rating of a shop (docs/09-RATINGS.md §2–3): one per user per shop.
 *
 * - Eligibility (RatingEligibility) is checked for both a new rating and an edit: outside the window of
 *   the last completed visit nothing can change (deleting is always possible: DeleteRating).
 * - Stars 1–5; text optional, plain, ≤ 1000 characters; health categories: stars only (text refused).
 * - At most RatingRules::SUBMISSIONS_PER_HOUR submissions per user per hour.
 * - Transaction: shop row lock → rating row (unique shop+user) → aggregate recalculated.
 * - An edit refers to the last visit again (`visited_at`), sets `edited_at` when something changed and
 *   keeps the moderation status: a hidden rating stays hidden until the Super Admin restores it.
 */
final class SubmitRating
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user, Shop $shop, mixed $stars, mixed $body, ?CarbonImmutable $now = null): ShopRating
    {
        $now ??= CarbonImmutable::now();
        $shop->loadMissing('category');
        $health = (bool) $shop->category?->is_health;

        $stars = filter_var($stars, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $body = RatingText::clean($body);

        if ($stars === false) {
            throw ValidationException::withMessages(['stars' => __('ratings.errors.stars')]);
        }

        if ($body !== null && $health) {
            throw ValidationException::withMessages(['body' => __('ratings.errors.health_text')]);
        }

        if ($body !== null && mb_strlen($body) > RatingRules::BODY_MAX) {
            throw ValidationException::withMessages(['body' => __('ratings.errors.body_max', ['max' => RatingRules::BODY_MAX])]);
        }

        $limiter = 'rating-submit:'.$user->id;

        if (RateLimiter::tooManyAttempts($limiter, RatingRules::SUBMISSIONS_PER_HOUR)) {
            throw ValidationException::withMessages(['rating' => __('ratings.errors.too_many')]);
        }

        $eligibility = RatingEligibility::for($user, $shop, $now);

        if (! $eligibility->allowed() || $eligibility->lastVisit === null) {
            throw ValidationException::withMessages(['rating' => $eligibility->message()]);
        }

        RateLimiter::hit($limiter, 3600);
        $visit = $eligibility->lastVisit;

        return DB::transaction(function () use ($user, $shop, $stars, $body, $visit, $now): ShopRating {
            ShopRatingAggregate::lock($shop->id);

            $rating = ShopRating::query()->withoutGlobalScopes()
                ->where('shop_id', $shop->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($rating === null) {
                $rating = (new ShopRating)->forceFill([
                    'shop_id' => $shop->id,
                    'user_id' => $user->id,
                ]);
            } elseif ($rating->stars !== $stars || $rating->body !== $body) {
                $rating->forceFill(['edited_at' => $now->utc()]);
            }

            $rating->forceFill([
                'customer_id' => $visit->customer_id,
                'appointment_id' => $visit->id,
                'visited_at' => $visit->starts_at,
                'stars' => $stars,
                'body' => $body,
            ])->save();

            ShopRatingAggregate::recalculate($shop->id);

            return $rating;
        });
    }
}
