<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Calendar;

use App\Actions\Booking\CancelAppointment;
use App\Actions\Booking\ChangeAppointmentStatus;
use App\Actions\Booking\UpdateInternalNote;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Calendar\BookingOutcome;
use App\Domain\Calendar\ShopBooking;
use App\Domain\Hours\LocalDateTime;
use App\Enums\AppointmentStatus;
use App\Livewire\Shop\Calendar\Concerns\LoadsShopAppointments;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Appointment detail panel (dialog) of the shop calendar. One dialog, three modes: `view` (details,
 * status actions, internal note, history), `edit` (date, time and member in one form: move and/or
 * reassign) and `cancel` (confirmation with an optional reason). The appointment ulid comes from the client, so every action re-loads
 * it inside this shop and authorises it (AppointmentPolicy::view / update / reassign / doubleBook).
 * All writes go through App\Actions\Booking\*.
 */
class AppointmentPanel extends Component
{
    use LoadsShopAppointments;

    /** Status changes offered as buttons (cancellation has its own form). */
    private const array STATUS_ACTIONS = ['confirmed', 'completed', 'no_show'];

    public const string MODE_VIEW = 'view';

    public const string MODE_EDIT = 'edit';

    public const string MODE_CANCEL = 'cancel';

    #[Locked]
    public Shop $shop;

    public ?string $ulid = null;

    /** view | edit | cancel (only changes what is shown: every action authorises on its own). */
    #[Locked]
    public string $mode = self::MODE_VIEW;

    public string $internalNote = '';

    public string $cancelReason = '';

    public string $rescheduleDate = '';

    public string $rescheduleTime = '';

    public string $rescheduleMember = '';

    /** @var list<string> */
    public array $conflicts = [];

    public bool $conflictOverlap = false;

    public bool $conflictOverridable = true;

    public bool $confirmOverride = false;

    public bool $confirmDoubleBook = false;

    public function mount(Shop $shop): void
    {
        $this->shop = $shop;
    }

    #[On('open-appointment')]
    public function open(string $ulid): void
    {
        $appointment = $this->findAppointment($ulid);
        Gate::authorize('view', $appointment);

        $this->resetErrorBag();
        $this->reset('mode', 'cancelReason', 'conflicts', 'conflictOverlap', 'conflictOverridable', 'confirmOverride', 'confirmDoubleBook');
        $this->ulid = $appointment->ulid;
        $this->fillFrom($appointment);

        $this->dispatch('open-modal', name: 'appointment-panel');
    }

    #[On('appointment-changed')]
    public function refreshIfOpen(?string $ulid = null): void
    {
        if ($this->ulid !== null && $this->ulid === $ulid) {
            $appointment = $this->findAppointment($this->ulid);
            Gate::authorize('view', $appointment);
            $this->fillFrom($appointment);
        }
    }

    public function close(): void
    {
        $this->reset('ulid', 'mode', 'internalNote', 'cancelReason', 'conflicts', 'conflictOverlap', 'conflictOverridable', 'confirmOverride', 'confirmDoubleBook');
    }

    /** Opens the edit form (date, time, member) with the current values. */
    public function startEdit(): void
    {
        $appointment = $this->current();
        Gate::authorize('update', $appointment);
        abort_unless($appointment->isActive(), 422);

        $this->resetErrorBag();
        $this->reset('conflicts', 'conflictOverlap', 'conflictOverridable', 'confirmOverride', 'confirmDoubleBook');
        $this->fillFrom($appointment);
        $this->mode = self::MODE_EDIT;
    }

    public function startCancel(): void
    {
        $appointment = $this->current();
        Gate::authorize('update', $appointment);
        abort_unless($appointment->isActive(), 422);

        $this->resetErrorBag();
        $this->cancelReason = '';
        $this->mode = self::MODE_CANCEL;
    }

    /** Back to the details without saving. */
    public function back(): void
    {
        $this->resetErrorBag();
        $this->reset('mode', 'cancelReason', 'conflicts', 'conflictOverlap', 'conflictOverridable', 'confirmOverride', 'confirmDoubleBook');

        if ($this->ulid !== null) {
            $this->fillFrom($this->current());
        }
    }

    public function saveNote(UpdateInternalNote $action): void
    {
        $appointment = $this->current();
        Gate::authorize('update', $appointment);

        $this->validate(
            ['internalNote' => ['nullable', 'string', 'max:'.UpdateInternalNote::MAX_LENGTH]],
            [],
            ['internalNote' => __('calendar.panel.internal_note')],
        );

        $action->handle($appointment, $this->internalNote);

        $this->dispatch('toast', type: 'success', message: __('calendar.panel.note_saved'));
    }

    public function changeStatus(string $status, ChangeAppointmentStatus $action): void
    {
        $appointment = $this->current();
        Gate::authorize('update', $appointment);

        $to = in_array($status, self::STATUS_ACTIONS, true) ? AppointmentStatus::from($status) : abort(422);

        try {
            $action->handle($appointment, $to, $this->user());
        } catch (BookingRuleViolation $exception) {
            $this->notifyError(BookingOutcome::fromException($exception));

            return;
        }

        $this->changed(__('calendar.panel.status_changed', ['status' => $to->label()]));
    }

    public function cancel(CancelAppointment $action): void
    {
        $appointment = $this->current();
        Gate::authorize('update', $appointment);

        $this->validate(
            ['cancelReason' => ['nullable', 'string', 'max:255']],
            [],
            ['cancelReason' => __('calendar.panel.cancel_reason')],
        );

        try {
            $action->handle($appointment, $this->user(), byCustomer: false, reason: trim($this->cancelReason) !== '' ? trim($this->cancelReason) : null);
        } catch (BookingRuleViolation $exception) {
            $this->notifyError(BookingOutcome::fromException($exception));

            return;
        }

        $this->reset('mode', 'cancelReason');
        $this->changed(__('calendar.panel.cancelled'));
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['rescheduleDate', 'rescheduleTime', 'rescheduleMember'], true)) {
            $this->reset('conflicts', 'conflictOverlap', 'conflictOverridable', 'confirmOverride', 'confirmDoubleBook');
        }
    }

    public function reschedule(ShopBooking $booking): void
    {
        $appointment = $this->current();
        Gate::authorize('update', $appointment);

        $this->validate([
            'rescheduleDate' => ['required', 'date_format:Y-m-d'],
            'rescheduleTime' => ['required', 'date_format:H:i'],
            'rescheduleMember' => ['required', 'integer'],
        ], [], [
            'rescheduleDate' => __('calendar.fields.date'),
            'rescheduleTime' => __('calendar.fields.time'),
            'rescheduleMember' => __('calendar.fields.member'),
        ]);

        $member = $this->findMember($this->rescheduleMember);
        if ($member->id !== $appointment->shop_member_id) {
            Gate::authorize('reassign', [$appointment, $member]);
        }

        try {
            $startsAt = LocalDateTime::toUtc($this->rescheduleDate, $this->rescheduleTime, $this->shop->timezone);
        } catch (InvalidArgumentException) {
            $this->addError('rescheduleDate', __('calendar.errors.invalid_time'));

            return;
        }

        $moved = ! $startsAt->equalTo($appointment->starts_at);
        $reassigned = $member->id !== $appointment->shop_member_id;

        if (! $moved && ! $reassigned) {
            $this->back();

            return;
        }

        $outcome = $booking->reschedule(
            $appointment,
            $startsAt,
            $member->id !== $appointment->shop_member_id ? $member : null,
            null,
            $this->user(),
            $this->confirmOverride,
            $this->confirmDoubleBook && Gate::allows('doubleBook', [Appointment::class, $this->shop]),
        );

        if ($outcome->status === BookingOutcome::CONFLICTS) {
            $this->mode = self::MODE_EDIT;
            $this->conflicts = $outcome->conflictLabels();
            $this->conflictOverlap = $outcome->hasOverlap();
            $this->conflictOverridable = $outcome->isOverridable();

            return;
        }

        if (! $outcome->isOk()) {
            $this->notifyError($outcome);

            return;
        }

        $this->reset('mode', 'conflicts', 'conflictOverlap', 'conflictOverridable', 'confirmOverride', 'confirmDoubleBook');
        $this->changed(match (true) {
            $moved && $reassigned => __('calendar.panel.moved_and_reassigned', ['name' => $member->display_name]),
            $reassigned => __('calendar.panel.reassigned', ['name' => $member->display_name]),
            default => __('calendar.panel.rescheduled'),
        });
    }

    public function render(): View
    {
        $appointment = null;
        $actions = [];
        $canUpdate = false;
        $members = collect();
        $performers = [];

        if ($this->ulid !== null) {
            $appointment = $this->findAppointment($this->ulid);
            Gate::authorize('view', $appointment);
            $appointment->load([
                'customer',
                'member:id,shop_id,display_name,calendar_color',
                'statusChanges.changedBy:id,first_name,last_name',
                'statusChanges.oldMember:id,shop_id,display_name',
                'statusChanges.newMember:id,shop_id,display_name',
            ]);

            $canUpdate = Gate::allows('update', $appointment);
            if ($canUpdate) {
                $actions = $this->statusActions($appointment);
            }
            if ($canUpdate && $this->mode === self::MODE_EDIT) {
                $members = $this->reassignableMembers($appointment);
                $performers = DB::table('staff_service')
                    ->where('shop_id', $this->shop->id)
                    ->where('service_id', $appointment->service_id)
                    ->pluck('shop_member_id')->map(fn ($id): int => (int) $id)->all();
            }
        }

        return view('livewire.shop.calendar.appointment-panel', [
            'appointment' => $appointment,
            'canUpdate' => $canUpdate,
            'actions' => $actions,
            'members' => $members,
            'performers' => $performers,
            'pendingChange' => $appointment !== null && $this->mode === self::MODE_EDIT ? $this->pendingChange($appointment, $members) : null,
            'mode' => $canUpdate && $appointment->isActive() ? $this->mode : self::MODE_VIEW,
            'canDoubleBook' => $appointment !== null && Gate::allows('doubleBook', [Appointment::class, $this->shop]),
            'isHealth' => (bool) $this->shop->category()->value('is_health'),
            'timezone' => $this->shop->timezone,
        ]);
    }

    /**
     * What the edit form would change, for the summary and the submit button.
     *
     * @param  Collection<int, ShopMember>  $members
     * @return array{moved: bool, reassigned: bool, startsAt: CarbonImmutable|null, member: ShopMember|null}
     */
    private function pendingChange(Appointment $appointment, Collection $members): array
    {
        try {
            $startsAt = LocalDateTime::toUtc($this->rescheduleDate, $this->rescheduleTime, $this->shop->timezone);
        } catch (InvalidArgumentException) {
            $startsAt = null;
        }

        $member = $members->firstWhere('id', (int) $this->rescheduleMember);

        return [
            'moved' => $startsAt !== null && ! $startsAt->equalTo($appointment->starts_at),
            'reassigned' => $member !== null && $member->id !== $appointment->shop_member_id,
            'startsAt' => $startsAt,
            'member' => $member,
        ];
    }

    private function current(): Appointment
    {
        abort_if($this->ulid === null, 404);

        return $this->findAppointment($this->ulid);
    }

    private function fillFrom(Appointment $appointment): void
    {
        $local = $appointment->starts_at->setTimezone($this->shop->timezone);

        $this->internalNote = (string) $appointment->internal_note;
        $this->rescheduleDate = $local->format('Y-m-d');
        $this->rescheduleTime = $local->format('H:i');
        $this->rescheduleMember = (string) $appointment->shop_member_id;
    }

    /**
     * Allowed transitions, minus "completed / no-show" before the appointment has started.
     *
     * @return list<AppointmentStatus>
     */
    private function statusActions(Appointment $appointment): array
    {
        $started = $appointment->starts_at->lessThanOrEqualTo(now());

        return array_values(array_filter(
            $appointment->status->allowedTransitions(),
            fn (AppointmentStatus $to): bool => in_array($to->value, self::STATUS_ACTIONS, true) && (! $to->requiresStarted() || $started),
        ));
    }

    /**
     * Members the appointment can be moved to (always includes the current one).
     *
     * @return Collection<int, ShopMember>
     */
    private function reassignableMembers(Appointment $appointment): Collection
    {
        return $this->shop->members()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get()
            ->filter(fn (ShopMember $member): bool => $member->id === $appointment->shop_member_id
                || Gate::allows('reassign', [$appointment, $member]))
            ->values();
    }

    private function changed(string $message): void
    {
        $this->dispatch('toast', type: 'success', message: $message);
        $this->dispatch('calendar-refresh');
    }

    private function notifyError(BookingOutcome $outcome): void
    {
        $this->dispatch('toast', type: 'error', message: (string) $outcome->message);
    }
}
