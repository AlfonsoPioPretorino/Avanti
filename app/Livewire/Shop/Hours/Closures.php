<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Hours;

use App\Actions\Hours\AcceptHolidays;
use App\Actions\Hours\CreateClosure;
use App\Actions\Hours\DeleteClosure;
use App\Domain\Booking\ShopCalendar;
use App\Domain\Calendar\PendingRequests;
use App\Domain\Calendar\UnavailableAppointments;
use App\Domain\Hours\HolidaySuggestions;
use App\Domain\Hours\LocalDateTime;
use App\Models\Closure;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Closures and Italian holiday suggestions (/gestione/{shop}/chiusure): whole days or, with "Solo in una
 * fascia oraria", a local time range on each day (e.g. closed 14:00–16:00). Owners manage; other members
 * see the upcoming closures only. Closure ids from the client are always looked up within this shop.
 */
#[Layout('components.layouts.shop')]
class Closures extends Component
{
    #[Locked]
    public Shop $shop;

    public string $startsOn = '';

    public string $endsOn = '';

    public string $reason = '';

    /** Closed only in a time range (fromTime–toTime, shop-local) on each day, instead of all day. */
    public bool $partial = false;

    public string $fromTime = '13:00';

    public string $toTime = '15:00';

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAny', [Closure::class, $shop]);

        $this->shop = $shop;
    }

    public function add(CreateClosure $action): void
    {
        $this->authorize('create', [Closure::class, $this->shop]);

        if ($this->endsOn === '') {
            $this->endsOn = $this->startsOn;
        }

        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        $this->validate([
            'startsOn' => ['required', 'date_format:Y-m-d'],
            'endsOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:startsOn'],
            'fromTime' => $this->partial ? $time : [],
            'toTime' => $this->partial ? [...$time, 'after:fromTime'] : [],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'toTime.after' => __('hours.validation.order'),
        ], [
            'startsOn' => __('hours.closures.fields.starts_on'),
            'endsOn' => __('hours.closures.fields.ends_on'),
            'fromTime' => __('hours.closures.fields.from_time'),
            'toTime' => __('hours.closures.fields.to_time'),
            'reason' => __('hours.closures.fields.reason'),
        ]);

        try {
            $closure = $action->handle(
                $this->shop,
                $this->startsOn,
                $this->endsOn,
                $this->reason,
                fromTime: $this->partial ? $this->fromTime : null,
                toTime: $this->partial ? $this->toTime : null,
            );
        } catch (InvalidArgumentException) {
            $this->addError('toTime', __('hours.validation.order'));

            return;
        }

        $this->reset('startsOn', 'endsOn', 'reason', 'partial', 'fromTime', 'toTime');
        $this->dispatch('toast', type: 'success', message: __('hours.closures.added'));
        $this->warnAboutBookings($closure);
    }

    /** Bookings already inside the new closure: warn now; the shop-wide banner keeps them in sight. */
    private function warnAboutBookings(Closure $closure): void
    {
        $viewer = PendingRequests::viewer($this->shop, auth()->user());
        $tz = $this->shop->timezone;
        $from = $closure->starts_on->toDateString();
        $to = ShopCalendar::addDays($closure->ends_on->toDateString(), 1);

        $affected = $viewer === null ? 0 : UnavailableAppointments::query($this->shop, $viewer)
            ->where('appointments.starts_at', '<', LocalDateTime::startOfDayUtc($to, $tz))
            ->where('appointments.ends_at', '>', LocalDateTime::startOfDayUtc($from, $tz))
            ->count();

        if ($affected > 0) {
            $this->dispatch('toast', type: 'error', message: trans_choice('calendar.unavailable.added_warning', $affected, ['count' => $affected]), timeout: 10000);
        }

        $this->dispatch('calendar-refresh');
    }

    public function delete(int $closureId, DeleteClosure $action): void
    {
        // Looked up through this shop: another shop's id is a 404, whatever the global scope does.
        $closure = $this->shop->closures()->findOrFail($closureId);

        $this->authorize('delete', $closure);

        $action->handle($closure);
        $this->dispatch('toast', type: 'success', message: __('hours.closures.deleted'));
        $this->dispatch('calendar-refresh');
    }

    public function acceptHoliday(string $id, AcceptHolidays $action): void
    {
        $this->authorize('create', [Closure::class, $this->shop]);

        try {
            $closure = $action->handle($this->shop, [$id]);
        } catch (InvalidArgumentException) {
            abort(422);
        }

        $this->dispatch('toast', type: 'success', message: __('hours.holidays.accepted'));
    }

    public function acceptAllHolidays(AcceptHolidays $action): void
    {
        $this->authorize('create', [Closure::class, $this->shop]);

        $ids = array_column(HolidaySuggestions::forShop($this->shop), 'id');

        if ($ids !== []) {
            $action->handle($this->shop, $ids);
        }

        $this->dispatch('toast', type: 'success', message: __('hours.holidays.accepted_all', ['count' => count($ids)]));
    }

    public function render(): View
    {
        $canEdit = Gate::allows('create', [Closure::class, $this->shop]);
        $today = CarbonImmutable::now($this->shop->timezone)->toDateString();

        return view('livewire.shop.hours.closures', [
            'canEdit' => $canEdit,
            'closures' => $this->shop->closures()
                ->whereDate('ends_on', '>=', $today)
                ->orderBy('starts_on')
                ->orderBy('id')
                ->get(),
            'suggestions' => $canEdit ? HolidaySuggestions::forShop($this->shop) : [],
        ])->layoutData([
            'title' => __('hours.closures.title'),
            'shopName' => $this->shop->name,
        ]);
    }
}
