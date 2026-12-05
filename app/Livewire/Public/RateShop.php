<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Actions\Rating\DeleteRating;
use App\Actions\Rating\SubmitRating;
use App\Domain\Ratings\RatingEligibility;
use App\Domain\Ratings\RatingRules;
use App\Domain\Ratings\RatingWindow;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * `/s/{slug}/valuta` (route `ratings.create`, auth + verified): create or edit the user's rating of a
 * public shop (docs/09-RATINGS.md §5). Not eligible → explanation instead of the form; a rating outside
 * the window can still be deleted. Every rule is re-checked by App\Actions\Rating\SubmitRating.
 */
class RateShop extends Component
{
    #[Locked]
    public int $shopId;

    public int $stars = 0;

    public string $body = '';

    public function mount(string $shop): void
    {
        $model = Shop::query()->publiclyVisible()->where('slug', $shop)->first();
        abort_if($model === null, 404);

        $this->shopId = $model->id;
        $existing = $this->existing();

        if ($existing !== null) {
            $this->stars = $existing->stars;
            $this->body = (string) $existing->body;
        }
    }

    public function save(SubmitRating $submit): void
    {
        $this->resetErrorBag();
        $shop = $this->shop();
        $hadRating = $this->existing() !== null;

        $submit->handle($this->user(), $shop, $this->stars, $this->isHealth($shop) ? null : $this->body);

        session()->flash('toast', ['type' => 'success', 'message' => $hadRating ? __('ratings.form.updated') : __('ratings.form.saved')]);
        $this->redirectRoute('account.ratings', navigate: false);
    }

    public function delete(DeleteRating $delete): void
    {
        $rating = $this->existing();

        if ($rating !== null) {
            $delete->handle($this->user(), $rating);
        }

        session()->flash('toast', ['type' => 'success', 'message' => __('ratings.form.deleted')]);
        $this->redirectRoute('account.ratings', navigate: false);
    }

    public function render(): View
    {
        $shop = $this->shop();
        $eligibility = RatingEligibility::for($this->user(), $shop);
        $existing = $this->existing();

        return view('livewire.public.rate-shop', [
            'shop' => $shop,
            'health' => $this->isHealth($shop),
            'eligibility' => $eligibility,
            'existing' => $existing,
            'visitDate' => $eligibility->lastVisit?->starts_at->setTimezone($shop->timezone),
            'lastDay' => $eligibility->lastVisit !== null ? RatingWindow::lastDay($eligibility->lastVisit->starts_at, $shop->timezone) : null,
            'bodyMax' => RatingRules::BODY_MAX,
        ])->layoutData([
            'title' => __('ratings.form.title', ['shop' => $shop->name]),
            'robots' => 'noindex, nofollow',
        ]);
    }

    private function shop(): Shop
    {
        $shop = Shop::query()->publiclyVisible()->with('category')->find($this->shopId);
        abort_if($shop === null, 404);

        return $shop;
    }

    private function existing(): ?ShopRating
    {
        return ShopRating::query()->withoutGlobalScopes()
            ->where('shop_id', $this->shopId)
            ->where('user_id', $this->user()->id)
            ->first();
    }

    private function isHealth(Shop $shop): bool
    {
        return (bool) $shop->category?->is_health;
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
