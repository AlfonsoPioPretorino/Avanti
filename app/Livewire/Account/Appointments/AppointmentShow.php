<?php

declare(strict_types=1);

namespace App\Livewire\Account\Appointments;

use App\Domain\CustomerBooking\BookingCatalog;
use App\Domain\CustomerBooking\CustomerBookingFlow;
use App\Domain\CustomerBooking\CustomerSlots;
use App\Domain\Ratings\RatingEligibility;
use App\Enums\AppointmentStatus;
use App\Livewire\Booking\Concerns\PicksDayAndSlot;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * `/account/appuntamenti/{ulid}`: detail of one of the user's appointments (AppointmentPolicy::viewAsCustomer,
 * 404 otherwise) with cancel and reschedule while allowed (manageAsCustomer + notice period, docs/04 §5;
 * a request still waiting for confirmation can be cancelled until it starts).
 * Rescheduling reuses the wizard's day/slot picker for the same service, same member or "anyone".
 */
class AppointmentShow extends Component
{
    use PicksDayAndSlot;

    public const int REASON_MAX = 255;

    #[Locked]
    public Appointment $appointment;

    #[Locked]
    public bool $rescheduling = false;

    /** Member chosen in the reschedule picker; null = "anyone". */
    #[Locked]
    public ?int $rescheduleMemberId = null;

    #[Locked]
    public ?string $newSlotKey = null;

    #[Locked]
    public ?string $notice = null;

    public string $cancelReason = '';

    /** Per-request cache (not part of the component state). */
    private ?Shop $shopCache = null;

    public function mount(Appointment $appointment): void
    {
        abort_unless(Gate::allows('viewAsCustomer', $appointment), 404);

        $this->appointment = $appointment;
    }

    public function startReschedule(): void
    {
        $this->authorizeChange();

        $service = $this->service();
        if ($service === null) {
            $this->notice = __('booking.errors.service_unavailable');

            return;
        }

        $current = app(BookingCatalog::class)->findMember($this->shop(), $service, $this->appointment->shop_member_id);
        $this->rescheduleMemberId = $current?->id;
        $this->newSlotKey = null;
        $this->notice = null;
        $this->rescheduling = true;
        $this->resetPicker();
    }

    public function stopReschedule(): void
    {
        $this->rescheduling = false;
        $this->newSlotKey = null;
        $this->notice = null;
    }

    public function chooseRescheduleMember(mixed $id): void
    {
        $this->authorizeChange();
        $service = $this->service();

        if (! $this->rescheduling || $service === null) {
            return;
        }

        if ($id === 'anyone') {
            $this->rescheduleMemberId = null;
        } else {
            $member = app(BookingCatalog::class)->findMember($this->shop(), $service, $id);

            if ($member === null) {
                $this->notice = __('booking_flow.errors.member_unavailable');

                return;
            }

            $this->rescheduleMemberId = $member->id;
        }

        $this->newSlotKey = null;
        $this->notice = null;
        $this->resetPicker();
    }

    public function pickNewSlot(mixed $key): void
    {
        $this->authorizeChange();
        $service = $this->service();

        if (! $this->rescheduling || $service === null) {
            return;
        }

        $slot = app(CustomerSlots::class)->find($this->shop(), $service, $this->pickerMember(), $key, ignoreAppointmentId: $this->appointment->id);

        if ($slot === null) {
            $this->notice = __('booking_flow.errors.slot_taken');
            $this->newSlotKey = null;

            return;
        }

        $this->newSlotKey = $slot->key;
        $this->notice = null;
    }

    public function confirmReschedule(CustomerBookingFlow $flow): void
    {
        $this->authorizeChange();
        $service = $this->service();
        $member = $this->pickerMember();

        if (! $this->rescheduling || $service === null || ($this->rescheduleMemberId !== null && $member === null)) {
            $this->notice = __('booking_flow.errors.member_unavailable');

            return;
        }

        $slot = app(CustomerSlots::class)->find($this->shop(), $service, $member, $this->newSlotKey, ignoreAppointmentId: $this->appointment->id);
        $result = $slot === null ? null : $flow->reschedule($this->appointment, $member, $slot, $this->user());

        if ($result === null || $result->slotTaken) {
            $this->newSlotKey = null;
            $this->notice = __('booking_flow.errors.slot_taken');

            return;
        }

        if (! $result->isOk()) {
            $this->addError('reschedule', (string) $result->error);

            return;
        }

        $this->appointment->refresh();
        $this->stopReschedule();
        $this->dispatch('toast', type: 'success', message: __('appointments.rescheduled'));
    }

    public function cancel(CustomerBookingFlow $flow): void
    {
        $this->authorizeChange();
        $this->validate(['cancelReason' => ['nullable', 'string', 'max:'.self::REASON_MAX]], [], ['cancelReason' => __('appointments.cancel.reason')]);

        $result = $flow->cancel($this->appointment, $this->user(), $this->cancelReason);

        if (! $result->isOk()) {
            $this->addError('cancel', (string) $result->error);

            return;
        }

        $this->appointment->refresh();
        $this->reset('cancelReason');
        $this->stopReschedule();
        $this->dispatch('close-modal', name: 'cancel-appointment');
        $this->dispatch('toast', type: 'success', message: __('appointments.cancelled'));
    }

    public function render(): View
    {
        $shop = $this->shop();
        $canChange = $this->canChange();
        $service = $canChange ? $this->service() : null;

        // Leave the picker when changes are no longer possible (notice passed, cancelled, service gone).
        $this->rescheduling = $this->rescheduling && $service !== null;

        $this->appointment->loadMissing(['member' => fn ($query) => $query->withoutGlobalScopes()]);

        return view('livewire.account.appointments.show', [
            'shop' => $shop,
            'canChange' => $canChange,
            'canCancel' => Gate::allows('manageAsCustomer', $this->appointment) && CustomerBookingFlow::canCancel($this->appointment, $shop),
            'canReschedule' => $service !== null,
            'members' => $this->rescheduling && $service !== null ? app(BookingCatalog::class)->eligibleMembers($shop, $service) : collect(),
            'picker' => $this->rescheduling ? $this->pickerData() : null,
            'rateLabel' => $this->rateLabel($shop),
            'newSlot' => $this->rescheduling && $service !== null && $this->newSlotKey !== null
                ? app(CustomerSlots::class)->find($shop, $service, $this->pickerMember(), $this->newSlotKey, ignoreAppointmentId: $this->appointment->id)
                : null,
        ])->layoutData(['title' => __('appointments.show.title')]);
    }

    /**
     * "Valuta" / "Modifica valutazione" on a completed visit while the user may rate the shop
     * (docs/09-RATINGS.md §5); null otherwise.
     */
    private function rateLabel(Shop $shop): ?string
    {
        if ($this->appointment->status !== AppointmentStatus::Completed || ! RatingEligibility::for($this->user(), $shop)->allowed()) {
            return null;
        }

        $rated = ShopRating::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->where('user_id', $this->user()->id)->exists();

        return $rated ? __('ratings.cta.appointment_edit') : __('ratings.cta.appointment');
    }

    protected function pickerShop(): Shop
    {
        return $this->shop();
    }

    protected function pickerService(): ?Service
    {
        return $this->service();
    }

    protected function pickerMember(): ?ShopMember
    {
        $service = $this->service();

        return $this->rescheduleMemberId === null || $service === null
            ? null
            : app(BookingCatalog::class)->findMember($this->shop(), $service, $this->rescheduleMemberId);
    }

    protected function pickerIgnoredAppointmentId(): ?int
    {
        return $this->appointment->id;
    }

    protected function onDayChanged(): void
    {
        $this->newSlotKey = null;
        $this->notice = null;
    }

    /** Online change window: active, the user's own, now <= starts_at − notice (the actions re-check under lock). */
    private function canChange(): bool
    {
        return Gate::allows('manageAsCustomer', $this->appointment)
            && CustomerBookingFlow::withinNotice($this->appointment, $this->shop());
    }

    private function authorizeChange(): void
    {
        Gate::authorize('manageAsCustomer', $this->appointment);
    }

    private function shop(): Shop
    {
        return $this->shopCache ??= Shop::withTrashed()->findOrFail($this->appointment->shop_id);
    }

    /** The appointment's service, when it can still be booked online (shop public, service active). */
    private function service(): ?Service
    {
        $catalog = app(BookingCatalog::class);

        return $catalog->isBookable($this->shop()) ? $catalog->findService($this->shop(), $this->appointment->service_id) : null;
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
