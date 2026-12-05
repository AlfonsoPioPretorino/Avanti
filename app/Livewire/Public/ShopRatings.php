<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Actions\Rating\ReportRating;
use App\Domain\Ratings\RatingEligibility;
use App\Domain\Ratings\RatingRules;
use App\Domain\Ratings\RatingSummary;
use App\Domain\Shop\PublicUrl;
use App\Enums\RatingReportReason;
use App\Models\RatingReport;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Valutazioni" section of the public shop page (docs/09-RATINGS.md §4): summary (average + distribution
 * from 3 ratings, else "Nuovo su Avanti"), published ratings newest first 10 at a time, "Segnala" for
 * logged-in users and the "Lascia una valutazione" button when the visitor may rate.
 */
class ShopRatings extends Component
{
    #[Locked]
    public int $shopId;

    #[Locked]
    public int $shown = RatingRules::PUBLIC_PER_PAGE;

    /** Rating being reported (ulid), chosen by startReport(). */
    #[Locked]
    public ?string $reporting = null;

    public string $reason = '';

    public string $note = '';

    /** The shop for this request only (not part of the component state): mount reuses the page's model. */
    private ?Shop $shopModel = null;

    public function mount(Shop $shop): void
    {
        $this->shopId = $shop->id;
        $this->shopModel = $shop->loadMissing('category');
    }

    public function more(): void
    {
        $this->shown += RatingRules::PUBLIC_PER_PAGE;
    }

    public function startReport(string $rating): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            session()->put('url.intended', PublicUrl::for($this->shop()).'#valutazioni');
            $this->redirectRoute('login');

            return;
        }

        $model = $this->find($rating);

        if ($model === null || $user->cannot('report', $model)) {
            return;
        }

        $this->reporting = $model->ulid;
        $this->reset('reason', 'note');
        $this->resetErrorBag();
        $this->dispatch('open-modal', name: 'report-rating');
    }

    public function report(ReportRating $report): void
    {
        $this->resetErrorBag();
        $user = auth()->user();
        $rating = $this->reporting !== null ? $this->find($this->reporting) : null;

        if (! $user instanceof User || $rating === null) {
            return;
        }

        $report->handle($user, $rating, $this->reason, $this->note);

        $this->reporting = null;
        $this->reset('reason', 'note');
        $this->dispatch('close-modal', name: 'report-rating');
        $this->dispatch('toast', type: 'success', message: __('ratings.report.done'));
    }

    public function render(): View
    {
        $shop = $this->shop();
        $health = (bool) $shop->category?->is_health;
        $user = auth()->user();
        $user = $user instanceof User ? $user : null;

        // The aggregate counts the published ratings: none → no list query.
        $ratings = $shop->rating_count === 0 ? new EloquentCollection : $shop->ratings()->published()
            ->with('user:id,first_name,last_name,deleted_at')
            ->latest('created_at')
            ->latest('id')
            ->limit($this->shown + 1)
            ->get();

        $own = $user === null ? null : $shop->ratings()->where('user_id', $user->id)->first();
        $eligibility = $user === null ? null : RatingEligibility::for($user, $shop);

        return view('livewire.public.shop-ratings', [
            'shop' => $shop,
            'health' => $health,
            'summary' => RatingSummary::withDistribution($shop),
            'ratings' => $ratings->take($this->shown),
            'hasMore' => $ratings->count() > $this->shown,
            'user' => $user,
            'canRate' => $eligibility?->allowed() ?? false,
            'hasOwn' => $own !== null,
            'reported' => $user === null || $ratings->isEmpty() ? [] : RatingReport::query()
                ->where('reporter_user_id', $user->id)
                ->whereIn('shop_rating_id', $ratings->modelKeys())
                ->pluck('shop_rating_id')
                ->all(),
            'reasons' => RatingReportReason::options(),
            'noteMax' => RatingRules::REPORT_NOTE_MAX,
        ]);
    }

    /** A published rating of THIS shop only: a forged ULID never reaches another shop's data. */
    private function find(string $ulid): ?ShopRating
    {
        return $this->shop()->ratings()->published()->where('ulid', $ulid)->first();
    }

    private function shop(): Shop
    {
        $shop = $this->shopModel ??= Shop::query()->publiclyVisible()->with('category:id,is_health')->find($this->shopId);
        abort_if($shop === null, 404);

        return $shop;
    }
}
