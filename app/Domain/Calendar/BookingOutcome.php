<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Domain\Booking\AvailabilityConflict;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Models\Appointment;

/**
 * Result of a shop-side booking attempt (ShopBooking): done, stopped on conflicts the user must
 * explicitly confirm, or refused by the engine with an Italian message.
 */
final readonly class BookingOutcome
{
    public const string OK = 'ok';

    public const string CONFLICTS = 'conflicts';

    public const string ERROR = 'error';

    /**
     * @param  list<AvailabilityConflict>  $conflicts
     */
    private function __construct(
        public string $status,
        public array $conflicts = [],
        public ?string $message = null,
        public ?Appointment $appointment = null,
    ) {}

    public static function ok(Appointment $appointment): self
    {
        return new self(self::OK, appointment: $appointment);
    }

    /**
     * @param  list<AvailabilityConflict>  $conflicts
     */
    public static function conflicts(array $conflicts): self
    {
        return new self(self::CONFLICTS, $conflicts);
    }

    public static function error(string $message): self
    {
        return new self(self::ERROR, message: $message);
    }

    public static function fromException(SlotNoLongerAvailable|BookingRuleViolation $exception): self
    {
        if ($exception instanceof BookingRuleViolation) {
            return self::error(__('booking.errors.'.$exception->reason));
        }

        $details = array_map(fn (AvailabilityConflict $c): string => $c->label(), $exception->conflicts);

        return new self(self::ERROR, $exception->conflicts, trim(__('booking.errors.slot_unavailable').' '.implode(' ', $details)));
    }

    public function isOk(): bool
    {
        return $this->status === self::OK;
    }

    public function hasOverlap(): bool
    {
        return in_array(AvailabilityConflict::Overlap, $this->conflicts, true);
    }

    /** False when a conflict can never be confirmed away (an appointment spanning midnight). */
    public function isOverridable(): bool
    {
        return ! in_array(AvailabilityConflict::SpansMidnight, $this->conflicts, true);
    }

    /**
     * @return list<string>
     */
    public function conflictLabels(): array
    {
        return array_map(fn (AvailabilityConflict $c): string => $c->label(), $this->conflicts);
    }

    /**
     * Payload for the calendar JS (drag & drop).
     *
     * @return array{status: string, message: string|null, conflicts: list<string>, overridable: bool, overlap: bool, canDoubleBook: bool}
     */
    public function toArray(bool $canDoubleBook): array
    {
        return [
            'status' => $this->status,
            'message' => $this->message,
            'conflicts' => $this->conflictLabels(),
            'overridable' => $this->isOverridable(),
            'overlap' => $this->hasOverlap(),
            'canDoubleBook' => $canDoubleBook,
        ];
    }
}
