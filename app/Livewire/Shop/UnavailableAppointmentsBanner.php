<?php

declare(strict_types=1);

namespace App\Livewire\Shop;

use App\Domain\Calendar\PendingRequests;
use App\Domain\Calendar\UnavailableAppointments;
use App\Models\Appointment;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Red alert at the top of every shop page (layouts/shop) while appointments fall during an absence of
 * their collaborator or a shop closure added after they were booked (UnavailableAppointments): the
 * first SHOWN, each linking to the calendar with the appointment open, so it can be moved or cancelled.
 * Renders nothing when there are none or without a usable membership. Refreshes after changes made on
 * the page (`calendar-refresh`) and every 60 s while the tab is visible.
 */
class UnavailableAppointmentsBanner extends Component
{
    public const int SHOWN = 5;

    #[Locked]
    public Shop $shop;

    public function mount(Shop $shop): void
    {
        $this->shop = $shop;
    }

    #[On('calendar-refresh')]
    public function refresh(): void
    {
        // Re-render only.
    }

    public function render(): View
    {
        $viewer = PendingRequests::viewer($this->shop, auth()->user());
        $count = 0;
        /** @var Collection<int, Appointment> $appointments */
        $appointments = collect();

        if ($viewer !== null) {
            $query = UnavailableAppointments::query($this->shop, $viewer);
            $count = (clone $query)->count();

            if ($count > 0) {
                $appointments = $query
                    ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'first_name', 'last_name']), 'member' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'display_name'])])
                    ->limit(self::SHOWN)
                    ->get();
            }
        }

        return view('livewire.shop.unavailable-appointments-banner', [
            'count' => $count,
            'appointments' => $appointments,
        ]);
    }
}
