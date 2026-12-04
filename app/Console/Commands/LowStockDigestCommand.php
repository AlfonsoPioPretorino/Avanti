<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Scheduler\SendLowStockDigests;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Scheduled daily at 08:00 Europe/Rome (routes/console.php). Rules: SendLowStockDigests. */
#[Signature('avanti:low-stock-digest')]
#[Description('E-mail shop owners the products at or below their low-stock threshold')]
class LowStockDigestCommand extends Command
{
    public function handle(SendLowStockDigests $digests): int
    {
        $count = $digests->handle();

        $this->components->info("Shops notified: {$count}.");

        return self::SUCCESS;
    }
}
