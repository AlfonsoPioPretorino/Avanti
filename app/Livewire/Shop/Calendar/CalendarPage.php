<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Calendar;

use App\Domain\Calendar\BookingOutcome;
use App\Domain\Calendar\CalendarBlocks;
use App\Domain\Calendar\CalendarFeed;
use App\Domain\Calendar\CalendarHours;
use App\Domain\Calendar\CalendarVersion;
use App\Domain\Calendar\ShopBooking;
use App\Domain\Calendar\TeamDay;
use App\Domain\Calendar\WallClock;
use App\Domain\Hours\EffectiveSchedule;
use App\Enums\AppointmentStatus;
use App\Livewire\Shop\Calendar\Concerns\LoadsShopAppointments;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * Shop calendar (/gestione/{shop}/calendario): FullCalendar day / week / month-list views fed per
 * visible range by events(), drag & drop and resize through move(). Staff without
 * `view_all_calendars` only ever see their own column. Members who see every calendar also get the
 * team view (one local day, one column per member, fed by team(); dropping a card on another column
 * reassigns it). Detail panel and manual booking are child
 * components (AppointmentPanel, ManualBooking); `?nuovo=1` opens the manual booking dialog.
 *
 * Times exchanged with the browser are shop-local wall-clock strings (App\Domain\Calendar\WallClock).
 * Live updates: the browser polls version() every POLL_SECONDS while the tab is visible and refetches
 * on change (new bookings, answers, moves, absences made elsewhere show up without a reload).
 */
#[Layout('components.layouts.shop')]
class CalendarPage extends Component
{
    use LoadsShopAppointments;

    public const int POLL_SECONDS = 20;

    #[Locked]
    public Shop $shop;

    /** Selected member id, '' = everyone (only for members who may see all calendars). */
    public string $member = '';

    public bool $showCancelled = false;

    public function mount(Shop $shop): void
    {
        Gate::authorize('viewAny', [Appointment::class, $shop]);

        $this->shop = $shop;

        $viewer = $this->viewer();
        if (! $this->canViewAllCalendars($viewer)) {
            $this->member = (string) $viewer->getKey();
        }

        if (request()->boolean('nuovo')) {
            $this->dispatch('open-manual-booking');
        }

        // `?appuntamento={ulid}` opens that appointment (links from the pending requests on the dashboard);
        // the panel authorises it like any other open.
        if (is_string($ulid = request()->query('appuntamento')) && Str::isUlid($ulid)) {
            $this->dispatch('open-appointment', ulid: Str::lower($ulid));
        }
    }

    public function updatedMember(): void
    {
        $this->dispatch('calendar-hours', ...$this->hours($this->selectedMember($this->viewer())));
    }

    /**
     * FullCalendar event source for local dates [$start, $end).
     *
     * @return list<array<string, mixed>>
     */
    #[Renderless]
    public function events(string $start, string $end, CalendarFeed $feed): array
    {
        Gate::authorize('viewAny', [Appointment::class, $this->shop]);

        try {
            [$fromUtc, $toUtc] = WallClock::dayRange($start, $end, $this->shop->timezone);
        } catch (InvalidArgumentException) {
            abort(422);
        }

        $viewer = $this->viewer();

        return $feed->events($this->shop, $viewer, $fromUtc, $toUtc, $this->selectedMember($viewer)?->id, $this->showCancelled);
    }

    /**
     * Background event source: closures, and time off when one member is shown (CalendarBlocks).
     *
     * @return list<array<string, mixed>>
     */
    #[Renderless]
    public function blocks(string $start, string $end, CalendarBlocks $blocks): array
    {
        Gate::authorize('viewAny', [Appointment::class, $this->shop]);

        try {
            [$fromUtc, $toUtc] = WallClock::dayRange($start, $end, $this->shop->timezone);
        } catch (InvalidArgumentException) {
            abort(422);
        }

        return $blocks->events($this->shop, $this->selectedMember($this->viewer()), $start, $end, $fromUtc, $toUtc);
    }

    /**
     * Team view: one local day ("Y-m-d") with a column per member (TeamDay). Only for members who may see
     * every calendar: the others only ever have their own column.
     *
     * @return array<string, mixed>
     */
    #[Renderless]
    public function team(string $date, TeamDay $team): array
    {
        Gate::authorize('viewAny', [Appointment::class, $this->shop]);

        $viewer = $this->viewer();
        abort_unless($this->canViewAllCalendars($viewer), 403);

        try {
            return $team->for($this->shop, $viewer, $date, $this->showCancelled);
        } catch (InvalidArgumentException) {
            abort(422);
        }
    }

    /**
     * Live updates: fingerprint of the visible calendar, polled by the browser (CalendarVersion). Staff who
     * only see their own calendar get their own fingerprint; the "everyone" view covers the whole shop.
     *
     * @return array{version: string, latestId: int}
     */
    #[Renderless]
    public function version(CalendarVersion $version): array
    {
        Gate::authorize('viewAny', [Appointment::class, $this->shop]);

        $viewer = $this->viewer();

        return $version->for($this->shop, $this->canViewAllCalendars($viewer) ? null : (int) $viewer->getKey());
    }

    /**
     * Drag & drop ($end null: keep the duration) or resize. In the team view a drop on another column also
     * passes that column's $member: the appointment is reassigned (AppointmentPolicy::reassign, as in the
     * detail panel). Conflicts come back for an explicit confirmation; the calendar reverts the event on
     * anything but `ok`.
     *
     * @return array{status: string, message: string|null, conflicts: list<string>, overlap: bool, canDoubleBook: bool}
     */
    #[Renderless]
    public function move(string $ulid, string $start, ?string $end, bool $confirmed, bool $doubleBook, ShopBooking $booking, int|string|null $member = null): array
    {
        $appointment = $this->findAppointment($ulid);
        Gate::authorize('update', $appointment);

        $target = $member === null ? null : $this->findMember($member);
        if ($target !== null && $target->id === $appointment->shop_member_id) {
            $target = null;
        }
        if ($target !== null) {
            Gate::authorize('reassign', [$appointment, $target]);
        }

        $canDoubleBook = Gate::allows('doubleBook', [Appointment::class, $this->shop]);

        try {
            $startsAt = WallClock::toUtc($start, $this->shop->timezone);
            $duration = $end === null ? null : (int) $startsAt->diffInMinutes(WallClock::toUtc($end, $this->shop->timezone), false);
        } catch (InvalidArgumentException) {
            return BookingOutcome::error(__('calendar.errors.invalid_time'))->toArray($canDoubleBook);
        }

        if ($duration !== null && ($duration < 5 || $duration > 480 || $duration % 5 !== 0)) {
            return BookingOutcome::error(__('booking.errors.invalid_duration'))->toArray($canDoubleBook);
        }

        $outcome = $booking->reschedule($appointment, $startsAt, $target, $duration, $this->user(), $confirmed, $doubleBook && $canDoubleBook);

        if ($outcome->isOk()) {
            $this->dispatch('appointment-changed', ulid: $appointment->ulid);

            return [...$outcome->toArray($canDoubleBook), 'message' => $target !== null
                ? __('calendar.moved_to', ['name' => $target->display_name])
                : __('calendar.moved')];
        }

        return $outcome->toArray($canDoubleBook);
    }

    public function render(): View
    {
        $viewer = $this->viewer();
        $canViewAll = $this->canViewAllCalendars($viewer);

        $teamView = $canViewAll && TeamDay::availableFor($this->shop);

        return view('livewire.shop.calendar.calendar-page', [
            'canViewAll' => $canViewAll,
            'members' => $canViewAll
                ? $this->shop->members()->where('is_active', true)->orderBy('sort_order')->orderBy('display_name')->get(['id', 'shop_id', 'display_name', 'calendar_color'])
                : collect(),
            'statuses' => [
                AppointmentStatus::Pending,
                AppointmentStatus::Confirmed,
                AppointmentStatus::Completed,
                AppointmentStatus::NoShow,
                AppointmentStatus::CancelledByShop,
            ],
            'config' => [
                'timezone' => $this->shop->timezone,
                // Team view (one column per member): only for members who see every calendar, 2+ bookable members.
                'teamView' => $teamView,
                'labels' => [
                    'day' => __('calendar.views.day'),
                    'week' => __('calendar.views.week'),
                    'month' => __('calendar.views.month'),
                    'today' => __('calendar.views.today'),
                    'empty' => __('calendar.views.empty'),
                    'previous' => __('calendar.views.previous'),
                    'next' => __('calendar.views.next'),
                    'todayHint' => __('calendar.views.today_hint'),
                    'viewHint' => __('calendar.views.view_hint', ['view' => '$0']),
                    'fullView' => __('calendar.views.full_view'),
                    'fullViewHint' => __('calendar.views.full_view_hint'),
                    'exitFullView' => __('calendar.views.exit_full_view'),
                    'exitFullViewHint' => __('calendar.views.exit_full_view_hint'),
                    'tooltipHint' => __('calendar.views.tooltip_hint'),
                    'moreHint' => trans_choice('calendar.views.more_hint', 2, ['count' => '$0']),
                    'moreHintOne' => trans_choice('calendar.views.more_hint', 1),
                    'close' => __('calendar.views.close'),
                    'error' => __('booking.errors.slot_unavailable'),
                    'newBooking' => __('calendar.live.new_booking'),
                    'unavailable' => __('calendar.unavailable.event_hint'),
                    'team' => __('calendar.views.team'),
                    'teamHint' => __('calendar.views.team_hint'),
                    'teamEmpty' => __('calendar.views.team_empty'),
                ],
                // Live updates: how often the open calendar checks for changes (CalendarVersion).
                'pollSeconds' => self::POLL_SECONDS,
                // `?data=2027-01-12` opens the calendar on that day (links from the dashboard).
                'initialDate' => is_string($date = request()->query('data')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null,
                ...$this->hours($this->selectedMember($viewer)),
            ],
        ])->layoutData([
            'title' => __('calendar.title'),
            'shopName' => $this->shop->name,
        ]);
    }

    /**
     * The member whose calendar is shown, null = everyone. Staff who may not see colleagues are always
     * pinned to themselves, whatever the client sends.
     */
    private function selectedMember(ShopMember $viewer): ?ShopMember
    {
        if (! $this->canViewAllCalendars($viewer)) {
            abort_unless($viewer->exists, 404);

            return $viewer;
        }

        return $this->member === '' ? null : $this->findMember($this->member);
    }

    /**
     * @return array{businessHours: list<array{daysOfWeek: list<int>, startTime: string, endTime: string}>, slotMinTime: string, slotMaxTime: string}
     */
    private function hours(?ShopMember $member): array
    {
        return CalendarHours::from($member !== null
            ? EffectiveSchedule::forMember($member, $this->shop)
            : EffectiveSchedule::forShop($this->shop));
    }
}
