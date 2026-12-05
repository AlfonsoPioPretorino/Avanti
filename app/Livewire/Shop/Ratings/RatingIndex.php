<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Ratings;

use App\Actions\Rating\DeleteRatingReply;
use App\Actions\Rating\ReplyToRating;
use App\Actions\Rating\ReportRating;
use App\Domain\Ratings\RatingRules;
use App\Domain\Ratings\RatingSummary;
use App\Enums\RatingReportReason;
use App\Models\RatingReport;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /gestione/{shop}/valutazioni (ShopPolicy::viewRatings, owners only; docs/09-RATINGS.md §6): summary,
 * published ratings newest first (20 per page, filter "senza risposta"), reply (not in health categories)
 * and report. Ratings are always looked up among THIS shop's published ratings: another shop's ULID is 404.
 */
#[Layout('components.layouts.shop')]
class RatingIndex extends Component
{
    use WithPagination;

    public const string FILTER_UNANSWERED = 'senza-risposta';

    #[Locked]
    public Shop $shop;

    #[Url(as: 'filtro', except: '')]
    public string $filter = '';

    #[Locked]
    public ?string $replyingTo = null;

    public string $reply = '';

    #[Locked]
    public ?string $reporting = null;

    public string $reason = '';

    public string $note = '';

    public function mount(Shop $shop): void
    {
        $this->authorize('viewRatings', $shop);

        $this->shop = $shop;
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function startReply(string $rating): void
    {
        $model = $this->find($rating);
        $this->authorize('reply', $model);

        $this->replyingTo = $model->ulid;
        $this->reply = (string) $model->reply_body;
        $this->resetErrorBag();
        $this->dispatch('open-modal', name: 'reply-rating');
    }

    public function saveReply(ReplyToRating $action): void
    {
        $this->resetErrorBag();
        $model = $this->find((string) $this->replyingTo);

        $action->handle($this->user(), $model, $this->reply);

        $this->reset('replyingTo', 'reply');
        $this->dispatch('close-modal', name: 'reply-rating');
        $this->dispatch('toast', type: 'success', message: __('ratings.owner.reply_saved'));
    }

    public function deleteReply(string $rating, DeleteRatingReply $action): void
    {
        $action->handle($this->user(), $this->find($rating));

        $this->dispatch('toast', type: 'success', message: __('ratings.owner.reply_deleted'));
    }

    public function startReport(string $rating): void
    {
        $model = $this->find($rating);
        $this->authorize('report', $model);

        $this->reporting = $model->ulid;
        $this->reset('reason', 'note');
        $this->resetErrorBag();
        $this->dispatch('open-modal', name: 'report-rating');
    }

    public function report(ReportRating $action): void
    {
        $this->resetErrorBag();
        $action->handle($this->user(), $this->find((string) $this->reporting), $this->reason, $this->note);

        $this->reset('reporting', 'reason', 'note');
        $this->dispatch('close-modal', name: 'report-rating');
        $this->dispatch('toast', type: 'success', message: __('ratings.report.done'));
    }

    public function render(): View
    {
        $this->authorize('viewRatings', $this->shop);

        $this->shop->refresh()->loadMissing('category:id,is_health');
        $health = (bool) $this->shop->category?->is_health;
        $unanswered = $this->filter === self::FILTER_UNANSWERED && ! $health;

        $ratings = $this->shop->ratings()->published()
            ->with('user:id,first_name,last_name,deleted_at')
            ->when($unanswered, fn ($query) => $query->whereNull('reply_body'))
            ->latest('created_at')
            ->latest('id')
            ->paginate(RatingRules::OWNER_PER_PAGE, pageName: 'pagina');

        return view('livewire.shop.ratings.index', [
            'ratings' => $ratings,
            'health' => $health,
            'unanswered' => $unanswered,
            'summary' => RatingSummary::withDistribution($this->shop),
            'reported' => RatingReport::query()
                ->where('reporter_user_id', $this->user()->id)
                ->whereIn('shop_rating_id', array_map(fn (ShopRating $rating): int => $rating->id, $ratings->items()))
                ->pluck('shop_rating_id')
                ->all(),
            'reasons' => RatingReportReason::options(),
            'noteMax' => RatingRules::REPORT_NOTE_MAX,
            'replyMax' => RatingRules::REPLY_MAX,
        ])->layoutData([
            'title' => __('ratings.owner.title'),
            'shopName' => $this->shop->name,
        ]);
    }

    private function find(string $ulid): ShopRating
    {
        $rating = $this->shop->ratings()->published()->where('ulid', $ulid)->first();
        abort_if($rating === null, 404);

        return $rating;
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
