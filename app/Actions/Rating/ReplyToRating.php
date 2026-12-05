<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Domain\Ratings\RatingRules;
use App\Models\ShopRating;
use App\Models\User;
use App\Notifications\Ratings\RatingReplied;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * An owner's public reply to a rating (docs/09-RATINGS.md §6): one per rating, plain text ≤ 1000,
 * editable. Never in health categories (ShopRatingPolicy::reply). The author is e-mailed about the first
 * reply only (RatingReplied, respects `notify_rating_invitations`), after the commit.
 */
final class ReplyToRating
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $owner, ShopRating $rating, mixed $body, ?CarbonImmutable $now = null): ShopRating
    {
        Gate::forUser($owner)->authorize('reply', $rating);

        $now ??= CarbonImmutable::now();
        $body = RatingText::clean($body);

        if ($body === null) {
            throw ValidationException::withMessages(['reply' => __('ratings.errors.reply_required')]);
        }

        if (mb_strlen($body) > RatingRules::REPLY_MAX) {
            throw ValidationException::withMessages(['reply' => __('ratings.errors.reply_max', ['max' => RatingRules::REPLY_MAX])]);
        }

        $first = DB::transaction(function () use ($owner, $rating, $body, $now): bool {
            $locked = ShopRating::query()->withoutGlobalScopes()->whereKey($rating->id)->lockForUpdate()->firstOrFail();
            $first = ! $locked->hasReply();

            if (! $first && $locked->reply_body === $body) {
                return false;
            }

            $locked->forceFill([
                'reply_body' => $body,
                'reply_by_user_id' => $owner->id,
                'replied_at' => $first ? $now->utc() : $locked->replied_at,
                'reply_edited_at' => $first ? null : $now->utc(),
            ])->save();

            return $first;
        });

        $rating->refresh();

        if ($first) {
            $rating->user?->notify(new RatingReplied($rating));
        }

        return $rating;
    }
}
