<?php

declare(strict_types=1);

namespace App\Livewire\Booking\Concerns;

use App\Domain\CustomerBooking\CustomerSlots;
use App\Domain\CustomerBooking\DayOption;
use App\Domain\CustomerBooking\SlotOption;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Livewire\Attributes\Locked;

/**
 * Day strip (pages of CustomerSlots::STRIP_DAYS days up to the horizon) + slots of the chosen day,
 * shared by the booking wizard and the customer reschedule. State changes only through these
 * methods (properties are locked); dates are validated against today … horizon.
 */
trait PicksDayAndSlot
{
    #[Locked]
    public int $page = 0;

    #[Locked]
    public ?string $date = null;

    abstract protected function pickerShop(): Shop;

    abstract protected function pickerService(): ?Service;

    /** Chosen member, null = "anyone". */
    abstract protected function pickerMember(): ?ShopMember;

    public function selectDay(mixed $date): void
    {
        $slots = app(CustomerSlots::class);

        if (! is_string($date) || ! $slots->isInRange($this->pickerShop(), $date)) {
            return;
        }

        $this->date = $date;
        $this->page = $slots->pageOf($this->pickerShop(), $date) ?? 0;
        $this->onDayChanged();
    }

    public function nextDays(): void
    {
        $this->page = min($this->page + 1, app(CustomerSlots::class)->lastPage($this->pickerShop()));
    }

    public function previousDays(): void
    {
        $this->page = max(0, $this->page - 1);
    }

    protected function onDayChanged(): void {}

    /** Appointment to treat as free while picking (the one being rescheduled); null when booking. */
    protected function pickerIgnoredAppointmentId(): ?int
    {
        return null;
    }

    /** Resets the picker to the first day with availability (or today). */
    protected function resetPicker(): void
    {
        $this->page = 0;
        $this->date = null;
        $service = $this->pickerService();

        if ($service === null) {
            return;
        }

        $slots = app(CustomerSlots::class);
        $last = $slots->lastPage($this->pickerShop());

        // Look ahead a few pages at most (≤ 5 queries each) for the first available day.
        for ($page = 0; $page <= min($last, 3); $page++) {
            foreach ($slots->strip($this->pickerShop(), $service, $this->pickerMember(), $page, ignoreAppointmentId: $this->pickerIgnoredAppointmentId()) as $day) {
                if ($day->available) {
                    $this->page = $page;
                    $this->date = $day->date;

                    return;
                }
            }
        }

        $this->date = $slots->today($this->pickerShop());
    }

    /**
     * @return array{days: list<DayOption>, slots: list<SlotOption>, hasPrevious: bool, hasNext: bool}
     */
    protected function pickerData(): array
    {
        $service = $this->pickerService();
        $slots = app(CustomerSlots::class);

        if ($service === null) {
            return ['days' => [], 'slots' => [], 'hasPrevious' => false, 'hasNext' => false];
        }

        $shop = $this->pickerShop();
        $member = $this->pickerMember();

        return [
            'days' => $slots->strip($shop, $service, $member, $this->page, ignoreAppointmentId: $this->pickerIgnoredAppointmentId()),
            'slots' => $this->date !== null ? $slots->slots($shop, $service, $member, $this->date, ignoreAppointmentId: $this->pickerIgnoredAppointmentId()) : [],
            'hasPrevious' => $this->page > 0,
            'hasNext' => $this->page < $slots->lastPage($shop),
        ];
    }
}
