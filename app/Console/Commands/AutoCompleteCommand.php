<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Scheduler\AutoCompleteAppointments;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Scheduled hourly (routes/console.php). Rules: AutoCompleteAppointments. */
#[Signature('avanti:auto-complete')]
#[Description('Mark past confirmed appointments as completed, per shop setting')]
class AutoCompleteCommand extends Command
{
    public function handle(AutoCompleteAppointments $autoComplete): int
    {
        $count = $autoComplete->handle();

        $this->components->info("Appointments completed: {$count}.");

        return self::SUCCESS;
    }
}
