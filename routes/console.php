<?php

declare(strict_types=1);

use App\Models\FeedbackReport;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduler (docs/02-ARCHITECTURE.md §6)
|--------------------------------------------------------------------------
| Production needs cron `* * * * * php artisan schedule:run` plus one `php artisan queue:work`
| process (the e-mails are queued on the `database` connection).
*/

Schedule::command('avanti:send-reminders')->everyFifteenMinutes()->withoutOverlapping(10);

Schedule::command('avanti:auto-complete')->hourly()->withoutOverlapping(60);

Schedule::command('avanti:holiday-reminders')->yearlyOn(12, 1, '09:00')->timezone('Europe/Rome')->withoutOverlapping();

// Inventory: owners of shops with products at or below their threshold (only when something is low).
Schedule::command('avanti:low-stock-digest')->dailyAt('08:00')->timezone('Europe/Rome')->withoutOverlapping();

// Ratings: "Com'è andata?" the day after a completed visit (docs/09-RATINGS.md §5).
Schedule::command('avanti:rating-invitations')->dailyAt('10:00')->timezone('Europe/Rome')->withoutOverlapping();

// Pilot feedback: reports and their screenshots are deleted 180 days after creation (docs/10-PILOT-FEEDBACK.md §8).
Schedule::command('model:prune', ['--model' => [FeedbackReport::class]])
    ->dailyAt('03:30')->timezone('Europe/Rome')->withoutOverlapping();
