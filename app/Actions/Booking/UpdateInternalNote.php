<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Models\Appointment;
use InvalidArgumentException;

/**
 * Edit the shop's private note on an appointment (never shown to the customer). Not a status change,
 * so no history row. Authorisation (AppointmentPolicy::update) is the caller's job.
 */
final class UpdateInternalNote
{
    public const int MAX_LENGTH = 2000;

    /**
     * @throws InvalidArgumentException when the note is longer than MAX_LENGTH
     */
    public function handle(Appointment $appointment, ?string $note): Appointment
    {
        $note = trim((string) $note);

        if (mb_strlen($note) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Internal note too long.');
        }

        $appointment->forceFill(['internal_note' => $note === '' ? null : $note])->save();

        return $appointment;
    }
}
