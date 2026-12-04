<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Hours;

use App\Actions\Hours\CreateTimeOff;
use App\Actions\Hours\DeleteTimeOff;
use App\Domain\Calendar\PendingRequests;
use App\Domain\Calendar\UnavailableAppointments;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Time off of one member (/gestione/{shop}/staff/{member}/assenze). Input and display are in the
 * shop timezone; storage is UTC (App\Actions\Hours\CreateTimeOff, DST rules in LocalDateTime).
 * Owners manage anyone's; a staff member sees only their own, read-only. Adding an absence over existing
 * bookings warns at once (UnavailableAppointments; the shop-wide banner keeps them in sight).
 */
#[Layout('components.layouts.shop')]
class StaffTimeOff extends Component
{
    #[Locked]
    public Shop $shop;

    #[Locked]
    public ShopMember $member;

    public bool $allDay = true;

    public string $startDate = '';

    public string $startTime = '09:00';

    public string $endDate = '';

    public string $endTime = '18:00';

    public string $reason = '';

    public function mount(Shop $shop, ShopMember $member): void
    {
        abort_unless($member->shop_id === $shop->id, 404);

        $this->authorize('viewAny', [TimeOff::class, $member]);

        $this->shop = $shop;
        $this->member = $member;
    }

    public function add(CreateTimeOff $action): void
    {
        abort_unless($this->member->shop_id === $this->shop->id, 404);
        $this->authorize('create', [TimeOff::class, $this->member]);

        if ($this->endDate === '') {
            $this->endDate = $this->startDate;
        }

        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        $this->validate([
            'startDate' => ['required', 'date_format:Y-m-d'],
            'endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:startDate'],
            'startTime' => $this->allDay ? [] : $time,
            'endTime' => $this->allDay ? [] : $time,
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], [
            'startDate' => __('hours.time_off.fields.start_date'),
            'endDate' => __('hours.time_off.fields.end_date'),
            'startTime' => __('hours.time_off.fields.start_time'),
            'endTime' => __('hours.time_off.fields.end_time'),
            'reason' => __('hours.time_off.fields.reason'),
        ]);

        try {
            $timeOff = $this->allDay
                ? $action->wholeDays($this->member, $this->startDate, $this->endDate, $this->reason)
                : $action->handle($this->member, $this->startDate, $this->startTime, $this->endDate, $this->endTime, $this->reason);
        } catch (InvalidArgumentException) {
            $this->addError('endTime', __('hours.time_off.validation.end_after_start'));

            return;
        }

        $this->reset('startDate', 'endDate', 'reason');
        $this->dispatch('toast', type: 'success', message: __('hours.time_off.added'));

        // Bookings already in this period: warn now; the banner on every shop page keeps them in sight.
        $viewer = PendingRequests::viewer($this->shop, auth()->user());
        $affected = $viewer === null ? 0 : UnavailableAppointments::query($this->shop, $viewer)
            ->where('appointments.shop_member_id', $this->member->id)
            ->where('appointments.starts_at', '<', $timeOff->ends_at)
            ->where('appointments.ends_at', '>', $timeOff->starts_at)
            ->count();

        if ($affected > 0) {
            $this->dispatch('toast', type: 'error', message: trans_choice('calendar.unavailable.added_warning', $affected, ['count' => $affected]), timeout: 10000);
        }

        $this->dispatch('calendar-refresh');
    }

    public function delete(int $timeOffId, DeleteTimeOff $action): void
    {
        // Looked up within this member (and so this shop): any other id is a 404.
        $timeOff = $this->member->timeOffs()->where('shop_id', $this->shop->id)->findOrFail($timeOffId);

        $this->authorize('delete', $timeOff);

        $action->handle($timeOff);
        $this->dispatch('toast', type: 'success', message: __('hours.time_off.deleted'));
        $this->dispatch('calendar-refresh');
    }

    public function render(): View
    {
        return view('livewire.shop.hours.staff-time-off', [
            'canEdit' => Gate::allows('create', [TimeOff::class, $this->member]),
            'timeOffs' => $this->member->timeOffs()
                ->where('shop_id', $this->shop->id)
                ->where('ends_at', '>', CarbonImmutable::now('UTC'))
                ->orderBy('starts_at')
                ->get(),
            'timezone' => $this->shop->timezone,
        ])->layoutData([
            'title' => __('hours.time_off.title', ['name' => $this->member->display_name]),
            'shopName' => $this->shop->name,
        ]);
    }
}
