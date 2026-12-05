<?php

declare(strict_types=1);

use App\Models\FeedbackReport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;

it('deletes reports older than 180 days with their screenshot and keeps newer ones', function () {
    Storage::fake(FeedbackReport::DISK);
    CarbonImmutable::setTestNow('2027-07-01 12:00:00');
    Storage::disk(FeedbackReport::DISK)->put('feedback/old.webp', 'x');
    Storage::disk(FeedbackReport::DISK)->put('feedback/new.webp', 'y');

    $old = FeedbackReport::factory()->create(['created_at' => '2027-01-01 11:00:00', 'screenshot_path' => 'feedback/old.webp']); // 181 days
    $kept = FeedbackReport::factory()->create(['created_at' => '2027-01-03 12:00:00', 'screenshot_path' => 'feedback/new.webp']); // 179 days

    $this->artisan('model:prune', ['--model' => [FeedbackReport::class]])->assertSuccessful();

    expect(FeedbackReport::query()->pluck('id')->all())->toBe([$kept->id]);
    Storage::disk(FeedbackReport::DISK)->assertMissing('feedback/old.webp');
    Storage::disk(FeedbackReport::DISK)->assertExists('feedback/new.webp');

    CarbonImmutable::setTestNow();
});

it('is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'model:prune') && str_contains((string) $event->command, 'FeedbackReport'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 3 * * *')
        ->and($event->timezone)->toBe('Europe/Rome');
});
