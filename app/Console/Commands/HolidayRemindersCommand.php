<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Scheduler\SendHolidayReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Scheduled yearly on 1 December, 09:00 Europe/Rome (routes/console.php). Rules: SendHolidayReminders. */
#[Signature('avanti:holiday-reminders')]
#[Description('E-mail shop owners the next year\'s public holidays not yet set as closures')]
class HolidayRemindersCommand extends Command
{
    public function handle(SendHolidayReminders $holidays): int
    {
        $count = $holidays->handle();

        $this->components->info("Shops notified: {$count}.");

        return self::SUCCESS;
    }
}
