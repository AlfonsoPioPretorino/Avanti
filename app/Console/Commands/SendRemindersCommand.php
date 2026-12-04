<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Scheduler\SendAppointmentReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Scheduled every 15 minutes (routes/console.php). Rules: SendAppointmentReminders. */
#[Signature('avanti:send-reminders')]
#[Description('Queue the 24-hour reminder e-mails for upcoming confirmed appointments')]
class SendRemindersCommand extends Command
{
    public function handle(SendAppointmentReminders $reminders): int
    {
        $count = $reminders->handle();

        $this->components->info("Reminders queued: {$count}.");

        return self::SUCCESS;
    }
}
