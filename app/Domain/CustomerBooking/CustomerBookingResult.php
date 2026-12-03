<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

use App\Models\Appointment;

/** Outcome of a customer booking / reschedule / cancellation, with the Italian message to show on failure. */
final readonly class CustomerBookingResult
{
    private function __construct(
        public ?Appointment $appointment,
        public ?string $error,
        public bool $slotTaken = false,
    ) {}

    public static function ok(Appointment $appointment): self
    {
        return new self($appointment, null);
    }

    public static function slotTaken(): self
    {
        return new self(null, __('booking_flow.errors.slot_taken'), true);
    }

    public static function error(string $message): self
    {
        return new self(null, $message);
    }

    public function isOk(): bool
    {
        return $this->appointment !== null;
    }
}
