<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Scheduler\SendRatingInvitations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Scheduled daily at 10:00 Europe/Rome (routes/console.php). Rules: SendRatingInvitations. */
#[Signature('avanti:rating-invitations')]
#[Description('E-mail customers who visited a shop yesterday an invitation to rate it')]
class RatingInvitationsCommand extends Command
{
    public function handle(SendRatingInvitations $invitations): int
    {
        $count = $invitations->handle();

        $this->components->info("Invitations sent: {$count}.");

        return self::SUCCESS;
    }
}
