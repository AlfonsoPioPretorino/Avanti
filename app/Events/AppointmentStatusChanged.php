<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Confirm / complete / no-show / no-show → completed (cancellations raise AppointmentCancelled).
 */
final class AppointmentStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Appointment $appointment,
        public AppointmentStatus $from,
    ) {}
}
