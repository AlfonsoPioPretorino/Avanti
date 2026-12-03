<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Appointment lifecycle (docs/04-BOOKING-ENGINE.md §6):
 *
 *   pending ──confirm──▶ confirmed ──complete──▶ completed
 *      │                     │  └──no_show──▶ no_show
 *      └──cancel──▶ cancelled_by_customer | cancelled_by_shop ◀──cancel──┘
 *
 * plus the shop correcting no_show → completed. Only `pending` and `confirmed` block the calendar.
 */
enum AppointmentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case CancelledByCustomer = 'cancelled_by_customer';
    case CancelledByShop = 'cancelled_by_shop';
    case NoShow = 'no_show';

    public function label(): string
    {
        return __('enums.appointment_status.'.$this->value);
    }

    /** Pending or confirmed: occupies the staff member's time. */
    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    public function isCancelled(): bool
    {
        return $this === self::CancelledByCustomer || $this === self::CancelledByShop;
    }

    /**
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Pending, self::Confirmed];
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return array_map(fn (self $status): string => $status->value, self::active());
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::CancelledByCustomer, self::CancelledByShop],
            self::Confirmed => [self::Completed, self::NoShow, self::CancelledByCustomer, self::CancelledByShop],
            self::NoShow => [self::Completed],
            self::Completed, self::CancelledByCustomer, self::CancelledByShop => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Statuses that describe what happened, so they can only be set once the appointment has started. */
    public function requiresStarted(): bool
    {
        return $this === self::Completed || $this === self::NoShow;
    }
}
