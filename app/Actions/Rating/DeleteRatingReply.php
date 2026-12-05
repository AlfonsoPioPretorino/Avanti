<?php

declare(strict_types=1);

namespace App\Actions\Rating;

use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/** An owner removes the shop's reply to a rating (docs/09-RATINGS.md §6). The rating itself is untouched. */
final class DeleteRatingReply
{
    /**
     * @throws AuthorizationException
     */
    public function handle(User $owner, ShopRating $rating): void
    {
        Gate::forUser($owner)->authorize('reply', $rating);

        ShopRating::query()->withoutGlobalScopes()->whereKey($rating->id)->update([
            'reply_body' => null,
            'reply_by_user_id' => null,
            'replied_at' => null,
            'reply_edited_at' => null,
        ]);

        $rating->refresh();
    }
}
