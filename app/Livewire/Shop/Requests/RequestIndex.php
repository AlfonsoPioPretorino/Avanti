<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Requests;

use App\Actions\Booking\CancelAppointment;
use App\Actions\Booking\ChangeAppointmentStatus;
use App\Domain\Calendar\PendingRequests;
use App\Livewire\Shop\Calendar\Concerns\AnswersPendingRequests;
use App\Models\Appointment;
use App\Models\Shop;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /gestione/{shop}/richieste: every online request waiting for confirmation (PendingRequests), paginated,
 * soonest first, filterable by member (members who may see colleagues) and period. Each row can be
 * confirmed or rejected in place; "Conferma selezionate" / "Rifiuta selezionate" answer the ticked rows
 * of the page one by one (lookup + policy + action each, AnswersPendingRequests). Rows open the calendar panel.
 */
#[Layout('components.layouts.shop')]
class RequestIndex extends Component
{
    use AnswersPendingRequests;
    use WithPagination;

    public const int PER_PAGE = 20;

    #[Locked]
    public Shop $shop;

    /** Member id, '' = everyone. Ignored for members who only see their own calendar. */
    #[Url(as: 'collaboratore', except: '')]
    public string $member = '';

    /** PendingRequests::PERIOD_* */
    #[Url(as: 'periodo', except: '')]
    public string $period = PendingRequests::PERIOD_ALL;

    /** @var list<string> ulids ticked for "Conferma selezionate" / "Rifiuta selezionate" */
    public array $selected = [];

    /** Request being rejected (modal) and the optional reason sent to the customer. */
    public string $rejecting = '';

    public string $rejectReason = '';

    public function mount(Shop $shop): void
    {
        Gate::authorize('viewAny', [Appointment::class, $shop]);

        $this->shop = $shop;
    }

    public function updatedMember(): void
    {
        $this->resetPage('pagina');
        $this->selected = [];
    }

    public function updatedPeriod(): void
    {
        $this->resetPage('pagina');
        $this->selected = [];
    }

    #[On('calendar-refresh')]
    public function refresh(): void
    {
        // Re-render only.
    }

    public function askReject(string $ulid): void
    {
        $appointment = $this->findAppointment($ulid);
        Gate::authorize('update', $appointment);

        $this->rejecting = $appointment->ulid;
        $this->rejectReason = '';
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'reject-request');
    }

    public function reject(CancelAppointment $action): void
    {
        $this->validate(
            ['rejecting' => ['required', 'string', 'ulid'], 'rejectReason' => ['nullable', 'string', 'max:255']],
            [],
            ['rejectReason' => __('requests.reject.reason')],
        );

        $reason = trim($this->rejectReason);

        if ($this->rejectAppointment($this->rejecting, $reason !== '' ? $reason : null, $action)) {
            $this->selected = array_values(array_diff($this->selected, [$this->rejecting]));
        }

        $this->reset('rejecting', 'rejectReason');
        $this->dispatch('close-modal', name: 'reject-request');
    }

    public function confirmSelected(ChangeAppointmentStatus $action): void
    {
        if (! $this->validSelection()) {
            return;
        }

        $this->confirmAppointments($this->selected, $action);
        $this->selected = [];
    }

    /** Opens the modal for rejecting the ticked rows (one optional reason for all of them). */
    public function askRejectSelected(): void
    {
        if (! $this->validSelection()) {
            return;
        }

        $this->rejectReason = '';
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'reject-selected');
    }

    public function rejectSelected(CancelAppointment $action): void
    {
        $this->validate(['rejectReason' => ['nullable', 'string', 'max:255']], [], ['rejectReason' => __('requests.reject.reason')]);

        if (! $this->validSelection()) {
            return;
        }

        $reason = trim($this->rejectReason);
        $this->rejectAppointments($this->selected, $reason !== '' ? $reason : null, $action);

        $this->selected = [];
        $this->reset('rejectReason');
        $this->dispatch('close-modal', name: 'reject-selected');
    }

    /** At most one page of well-formed ulids, and at least one (toast otherwise). */
    private function validSelection(): bool
    {
        $this->validate([
            'selected' => ['array', 'max:'.self::PER_PAGE],
            'selected.*' => ['string', 'ulid'],
        ]);

        if ($this->selected === []) {
            $this->dispatch('toast', type: 'error', message: __('requests.errors.none_selected'));

            return false;
        }

        return true;
    }

    /**
     * @return LengthAwarePaginator<int, Appointment>
     */
    private function requests(): LengthAwarePaginator
    {
        $viewer = $this->viewer();
        $memberId = $this->canViewAllCalendars($viewer) && $this->member !== '' ? $this->findMember($this->member)->id : null;
        $period = in_array($this->period, [PendingRequests::PERIOD_TODAY, PendingRequests::PERIOD_WEEK], true) ? $this->period : PendingRequests::PERIOD_ALL;

        return PendingRequests::filtered($viewer, $this->shop, $memberId, $period)
            ->with(['customer:id,shop_id,ulid,first_name,last_name,deleted_at', 'member:id,shop_id,display_name,calendar_color'])
            ->paginate(self::PER_PAGE, pageName: 'pagina');
    }

    public function render(): View
    {
        $viewer = $this->viewer();
        $canViewAll = $this->canViewAllCalendars($viewer);
        $requests = $this->requests();

        // Answering the last rows of the last page would leave an empty page: go back to the last one.
        if ($requests->isEmpty() && $requests->currentPage() > 1) {
            $this->setPage(max(1, $requests->lastPage()), 'pagina');
            $requests = $this->requests();
        }

        // Keeps the navigation badge in step after quick answers (x-ui.nav-item `countEvent`).
        $this->dispatch('pending-requests-count', count: PendingRequests::query($viewer)->count());

        return view('livewire.shop.requests.index', [
            'requests' => $requests,
            'canViewAll' => $canViewAll,
            'members' => $canViewAll
                ? $this->shop->members()->where('is_active', true)->orderBy('sort_order')->orderBy('display_name')->get(['id', 'shop_id', 'display_name'])
                : collect(),
            'answerable' => $this->answerable(collect($requests->items())),
            'periods' => [
                PendingRequests::PERIOD_ALL => __('requests.filters.period_all'),
                PendingRequests::PERIOD_TODAY => __('requests.filters.period_today'),
                PendingRequests::PERIOD_WEEK => __('requests.filters.period_week'),
            ],
        ])->layoutData([
            'title' => __('requests.title'),
            'shopName' => $this->shop->name,
        ]);
    }
}
