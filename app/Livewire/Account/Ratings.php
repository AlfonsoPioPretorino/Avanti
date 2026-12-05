<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Actions\Rating\DeleteRating;
use App\Domain\Ratings\RatingEligibility;
use App\Domain\Ratings\RatingWindow;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * `/account/valutazioni` "Le mie valutazioni" (docs/09-RATINGS.md §5): the user's ratings, newest first,
 * with edit (while the window is open) and delete (always). A rating hidden by moderation shows the reason.
 */
class Ratings extends Component
{
    /** Rating chosen for deletion (confirmation modal). */
    #[Locked]
    public ?string $deleting = null;

    public function confirmDelete(string $rating): void
    {
        $this->deleting = $this->find($rating)?->ulid;

        if ($this->deleting !== null) {
            $this->dispatch('open-modal', name: 'delete-rating');
        }
    }

    public function delete(DeleteRating $delete): void
    {
        $rating = $this->deleting !== null ? $this->find($this->deleting) : null;
        $this->deleting = null;
        $this->dispatch('close-modal', name: 'delete-rating');

        if ($rating === null) {
            return;
        }

        $delete->handle($this->user(), $rating);
        $this->dispatch('toast', type: 'success', message: __('ratings.form.deleted'));
    }

    public function render(): View
    {
        $user = $this->user();
        $ratings = $user->ratings()->latest('created_at')->latest('id')->get();
        $shops = Shop::query()->withTrashed()->with('category:id,is_health')->whereIn('id', $ratings->pluck('shop_id'))->get()->keyBy('id');

        $rows = $ratings->map(function (ShopRating $rating) use ($shops, $user): array {
            $shop = $shops->get($rating->shop_id);
            $public = $shop instanceof Shop && $shop->isActive() && $shop->is_published && ! $shop->trashed();
            $eligibility = $public ? RatingEligibility::for($user, $shop) : null;

            return [
                'rating' => $rating,
                'shop' => $shop,
                'public' => $public,
                'health' => (bool) $shop?->category?->is_health,
                'editable' => $eligibility?->allowed() ?? false,
                'lastDay' => $eligibility?->allowed() && $eligibility->lastVisit !== null
                    ? RatingWindow::lastDay($eligibility->lastVisit->starts_at, $shop->timezone)
                    : null,
            ];
        });

        return view('livewire.account.ratings', ['rows' => $rows])
            ->layoutData(['title' => __('ratings.account.title')]);
    }

    /** One of the CURRENT user's ratings: a forged ULID never reaches another user's data. */
    private function find(string $ulid): ?ShopRating
    {
        return $this->user()->ratings()->where('ulid', $ulid)->first();
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
