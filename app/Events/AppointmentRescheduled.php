<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An appointment was moved, resized or reassigned. Carries the previous start and member.
 */
final class AppointmentRescheduled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Appointment $appointment,
        public CarbonImmutable $previousStartsAt,
        public int $previousMemberId,
        public bool $byCustomer = false,
    ) {}
}
