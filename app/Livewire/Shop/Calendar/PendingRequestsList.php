<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Calendar;

use App\Domain\Calendar\PendingRequests;
use App\Livewire\Shop\Calendar\Concerns\AnswersPendingRequests;
use App\Models\Appointment;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Online requests waiting for confirmation (PendingRequests), on the calendar and the dashboard: a
 * compact banner with the first SHOWN requests (quick "Conferma" each), "Vedi tutte (N)" to the
 * paginated page (shop.requests.index) and, past SHOWN, collapsible (state kept in localStorage) so it
 * never pushes the calendar off screen. Renders nothing when there are none. Refreshes after any change made from the appointment panel
 * (`calendar-refresh`) and every 60 s while the tab is visible, so a new request shows up without a
 * reload; on the calendar a change in the count also refreshes the calendar.
 */
class PendingRequestsList extends Component
{
    use AnswersPendingRequests;

    public const int SHOWN = 3;

    #[Locked]
    public Shop $shop;

    /** On the calendar page rows open the panel in place; elsewhere they link to the calendar. */
    #[Locked]
    public bool $inCalendar = false;

    #[Locked]
    public ?int $lastCount = null;

    public function mount(Shop $shop, bool $inCalendar = false): void
    {
        $this->shop = $shop;
        $this->inCalendar = $inCalendar;
    }

    #[On('calendar-refresh')]
    public function refresh(): void
    {
        // Re-render only (the count is read in render()).
    }

    public function render(): View
    {
        $query = PendingRequests::query($this->currentMembership());
        $count = (clone $query)->count();

        if ($this->inCalendar && $this->lastCount !== null && $count > $this->lastCount) {
            $this->dispatch('calendar-refresh');
        }
        $this->lastCount = $count;
        // Keeps the navigation badge in step without a reload (x-ui.nav-item `countEvent`).
        $this->dispatch('pending-requests-count', count: $count);

        /** @var Collection<int, Appointment> $requests */
        $requests = $count === 0 ? collect() : $query->with(['customer:id,first_name,last_name', 'member:id,display_name'])->limit(self::SHOWN)->get();

        return view('livewire.shop.calendar.pending-requests-list', [
            'count' => $count,
            'requests' => $requests,
            'answerable' => $this->answerable($requests),
        ]);
    }
}
