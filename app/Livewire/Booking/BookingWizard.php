<?php

declare(strict_types=1);

namespace App\Livewire\Booking;

use App\Domain\CustomerBooking\BookingCatalog;
use App\Domain\CustomerBooking\CustomerBookingFlow;
use App\Domain\CustomerBooking\CustomerSlots;
use App\Domain\CustomerBooking\PendingBooking;
use App\Domain\CustomerBooking\SlotOption;
use App\Livewire\Booking\Concerns\PicksDayAndSlot;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Online booking wizard `/prenota/{shop:slug}` (docs/01-PRODUCT-SPEC.md §4.4):
 * service → staff or "Chiunque" → day + slot → review → confirm.
 *
 * Browsing needs no login. On confirm, guests / unverified users are sent to login / email
 * verification with the selection kept in the session (PendingBooking) and the wizard as intended
 * URL; it is restored on the review step when they come back. Every id and the slot are re-resolved
 * server side (BookingCatalog, CustomerSlots::find); the booking itself goes through
 * CustomerBookingFlow → App\Actions\Booking\CreateAppointment, which re-validates under lock.
 */
class BookingWizard extends Component
{
    use PicksDayAndSlot;

    public const array STEPS = ['service', 'staff', 'slot', 'review'];

    public const int NOTE_MAX = 500;

    #[Locked]
    public Shop $shop;

    #[Locked]
    public string $step = 'service';

    #[Locked]
    public ?int $serviceId = null;

    #[Locked]
    public ?int $memberId = null;

    #[Locked]
    public ?string $slotKey = null;

    #[Locked]
    public bool $submitted = false;

    public string $note = '';

    /** Friendly message shown above the current step (e.g. "this time was just taken"). */
    #[Locked]
    public ?string $notice = null;

    /** Step at the start of this request (not persisted), to tell the browser when the step changed. */
    private ?string $stepBeforeRequest = null;

    public function mount(Shop $shop, BookingCatalog $catalog): void
    {
        abort_unless($catalog->isBookable($shop), 404);

        $this->shop = $shop;

        $pending = PendingBooking::pull(session()->driver(), $shop);

        if ($pending !== null) {
            $this->restore($pending, $catalog);

            return;
        }

        $preselected = $catalog->findService($shop, request()->query('servizio'));
        if ($preselected !== null) {
            $this->serviceId = $preselected->id;
            $this->step = 'staff';
        }
    }

    public function chooseService(mixed $id): void
    {
        $service = app(BookingCatalog::class)->findService($this->shop, $id);

        if ($service === null) {
            $this->notice = __('booking_flow.errors.service_unavailable');
            $this->step = 'service';

            return;
        }

        $this->serviceId = $service->id;
        $this->memberId = null;
        $this->slotKey = null;
        $this->notice = null;
        $this->step = 'staff';
    }

    /** "anyone" or a member id eligible for the chosen service. */
    public function chooseMember(mixed $id): void
    {
        $service = $this->service();

        if ($service === null) {
            return;
        }

        if ($id === 'anyone') {
            $this->memberId = null;
        } else {
            $member = app(BookingCatalog::class)->findMember($this->shop, $service, $id);

            if ($member === null) {
                $this->notice = __('booking_flow.errors.member_unavailable');

                return;
            }

            $this->memberId = $member->id;
        }

        $this->slotKey = null;
        $this->notice = null;
        $this->step = 'slot';
        $this->resetPicker();
    }

    public function chooseSlot(mixed $key): void
    {
        $service = $this->service();

        if ($service === null || $this->step !== 'slot') {
            return;
        }

        $member = $this->member();
        if ($this->memberGone($member)) {
            $this->memberUnavailable();

            return;
        }

        $slot = app(CustomerSlots::class)->find($this->shop, $service, $member, $key);

        if ($slot === null) {
            $this->notice = __('booking_flow.errors.slot_taken');

            return;
        }

        $this->slotKey = $slot->key;
        $this->notice = null;
        $this->step = 'review';
    }

    /** Back to an earlier step (never forward: forward steps need a valid choice). */
    public function goTo(string $step): void
    {
        $current = array_search($this->step, self::STEPS, true);
        $target = array_search($step, self::STEPS, true);

        if ($target === false || $current === false || $target >= $current || ($target > 0 && $this->service() === null)) {
            return;
        }

        $this->step = $step;
        $this->notice = null;
        $this->resetErrorBag();

        if ($step === 'slot' && $this->date === null) {
            $this->resetPicker();
        }
    }

    public function confirm(CustomerBookingFlow $flow): void
    {
        if ($this->submitted || $this->step !== 'review') {
            return;
        }

        $this->validate(['note' => ['nullable', 'string', 'max:'.self::NOTE_MAX]], [], ['note' => __('booking_flow.review.note')]);

        $service = $this->service();
        if ($service === null) {
            $this->restart(__('booking_flow.errors.service_unavailable'));

            return;
        }

        $member = $this->member();
        if ($this->memberGone($member)) {
            $this->memberUnavailable();

            return;
        }

        $slot = app(CustomerSlots::class)->find($this->shop, $service, $member, $this->slotKey);
        if ($slot === null) {
            $this->slotTaken();

            return;
        }

        $user = auth()->user();

        if (! $user instanceof User || ! $user->hasVerifiedEmail()) {
            $this->sendToAuth($service, $slot, $user);

            return;
        }

        $result = $flow->book($this->shop, $service, $member, $slot, $user, $this->note);

        if ($result->appointment !== null) {
            $this->submitted = true;
            $this->redirectRoute('booking.confirmed', ['shop' => $this->shop, 'appointment' => $result->appointment]);

            return;
        }

        if ($result->slotTaken) {
            $this->slotTaken();

            return;
        }

        $this->addError('confirm', (string) $result->error);
    }

    public function hydrate(): void
    {
        $this->stepBeforeRequest = $this->step;
    }

    /**
     * Accessibility hook: after a step change the view moves focus to the new step heading and announces
     * "Passo n di 4" in a live region (docs/06-UI-GUIDELINES.md, Accessibility). Runs after render(),
     * which may itself bounce the wizard back to an earlier step.
     */
    public function rendered(): void
    {
        if ($this->stepBeforeRequest === null || $this->stepBeforeRequest === $this->step) {
            return;
        }

        $position = (int) array_search($this->step, self::STEPS, true) + 1;

        $this->dispatch(
            'booking-step-changed',
            step: $this->step,
            announcement: __('booking_flow.steps.announce', [
                'n' => $position,
                'total' => count(self::STEPS),
                'step' => __('booking_flow.steps.'.$this->step),
            ]),
        );
    }

    public function render(): View
    {
        $catalog = app(BookingCatalog::class);
        $service = $this->service();
        $member = $this->member();

        if ($service === null && $this->step !== 'service') {
            $this->restart(__('booking_flow.errors.service_unavailable'));
        } elseif ($this->memberGone($member) && in_array($this->step, ['slot', 'review'], true)) {
            $this->memberUnavailable();
        }

        // May bounce back to the slot step when the chosen time was taken meanwhile.
        $slot = $this->step === 'review' && $service !== null ? $this->reviewSlot($service, $member) : null;

        return view('livewire.booking.wizard', [
            'groups' => $this->step === 'service' ? $catalog->groupedServices($this->shop) : [],
            'service' => $service,
            'member' => $member,
            'members' => $this->step === 'staff' && $service !== null ? $catalog->eligibleMembers($this->shop, $service) : collect(),
            'picker' => $this->step === 'slot' ? $this->pickerData() : null,
            'chosenSlot' => $slot,
            'isHealth' => (bool) $this->shop->category()->value('is_health'),
            'noticeHours' => $this->shop->booking_settings->cancellationNoticeHours,
            'isGuest' => ! auth()->check(),
        ])->layoutData(['title' => __('booking_flow.title', ['shop' => $this->shop->name])]);
    }

    protected function pickerShop(): Shop
    {
        return $this->shop;
    }

    protected function pickerService(): ?Service
    {
        return $this->service();
    }

    protected function pickerMember(): ?ShopMember
    {
        return $this->member();
    }

    protected function onDayChanged(): void
    {
        $this->notice = null;
        $this->slotKey = null;
    }

    private function service(): ?Service
    {
        return $this->serviceId === null ? null : app(BookingCatalog::class)->findService($this->shop, $this->serviceId);
    }

    private function member(): ?ShopMember
    {
        $service = $this->service();

        return $this->memberId === null || $service === null
            ? null
            : app(BookingCatalog::class)->findMember($this->shop, $service, $this->memberId);
    }

    /** The chosen slot for the review summary; bounces back to the slot step when it is gone. */
    private function reviewSlot(Service $service, ?ShopMember $member): ?SlotOption
    {
        $slot = app(CustomerSlots::class)->find($this->shop, $service, $member, $this->slotKey);

        if ($slot === null && ! $this->submitted) {
            $this->slotTaken();
        }

        return $slot;
    }

    private function slotTaken(): void
    {
        $start = SlotOption::parseKey($this->slotKey);
        $this->slotKey = null;
        $this->notice = __('booking_flow.errors.slot_taken');
        $this->step = 'slot';

        $date = $start?->setTimezone($this->shop->timezone)->format('Y-m-d');
        if ($date !== null && app(CustomerSlots::class)->isInRange($this->shop, $date)) {
            $this->date = $date;
            $this->page = app(CustomerSlots::class)->pageOf($this->shop, $date) ?? 0;
        } else {
            $this->resetPicker();
        }
    }

    /** A specific member was chosen but can no longer be booked for the service (never fall back to "anyone" silently). */
    private function memberGone(?ShopMember $member): bool
    {
        return $this->memberId !== null && $member === null;
    }

    private function memberUnavailable(): void
    {
        $this->reset('memberId', 'slotKey', 'date', 'page');
        $this->step = 'staff';
        $this->notice = __('booking_flow.errors.member_unavailable');
    }

    private function restart(string $notice): void
    {
        $this->reset('serviceId', 'memberId', 'slotKey', 'date', 'page');
        $this->step = 'service';
        $this->notice = $notice;
    }

    /** Keep the selection and go through login (guests) or email verification, then come back here. */
    private function sendToAuth(Service $service, SlotOption $slot, ?User $user): void
    {
        (new PendingBooking($this->shop->id, $service->id, $this->memberId, $slot->key, $this->note, CarbonImmutable::now()))
            ->store(session()->driver());

        redirect()->setIntendedUrl(route('booking.create', ['shop' => $this->shop]));

        if ($user === null) {
            session()->flash('status', __('booking_flow.auth.login_required', [
                'when' => DateFormat::weekdayDayMonth($slot->startsAt, $this->shop->timezone),
                'time' => DateFormat::time($slot->startsAt, $this->shop->timezone),
            ]));
            $this->redirectRoute('login');

            return;
        }

        session()->flash('status', __('booking_flow.auth.verify_required'));
        $this->redirectRoute('verification.notice');
    }

    private function restore(PendingBooking $pending, BookingCatalog $catalog): void
    {
        $this->note = mb_substr($pending->note, 0, self::NOTE_MAX);
        $service = $catalog->findService($this->shop, $pending->serviceId);

        if ($service === null) {
            $this->notice = __('booking_flow.errors.service_unavailable');

            return;
        }

        $this->serviceId = $service->id;

        if ($pending->memberId !== null) {
            $member = $catalog->findMember($this->shop, $service, $pending->memberId);

            if ($member === null) {
                $this->step = 'staff';
                $this->notice = __('booking_flow.errors.member_unavailable');

                return;
            }

            $this->memberId = $member->id;
        }

        $this->slotKey = $pending->slotKey;
        $this->step = 'review';
        $this->notice = __('booking_flow.restored');

        if (app(CustomerSlots::class)->find($this->shop, $service, $this->member(), $pending->slotKey) === null) {
            $this->slotTaken();
        }
    }
}
