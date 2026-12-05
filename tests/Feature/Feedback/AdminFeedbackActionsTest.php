<?php

declare(strict_types=1);

use App\Actions\Feedback\ChangeFeedbackStatus;
use App\Actions\Feedback\DeleteFeedbackReport;
use App\Enums\FeedbackStatus;
use App\Models\AuditLog;
use App\Models\FeedbackReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->report = FeedbackReport::factory()->fromUser()->create(['reporter_name' => 'Marta Rossi']);
});

describe('ChangeFeedbackStatus', function () {
    it('sets status, timestamp and notes and audits from/to only', function () {
        CarbonImmutable::setTestNow('2027-01-12 09:30:00');

        expect(app(ChangeFeedbackStatus::class)->handle($this->admin, $this->report, FeedbackStatus::Fixed, ' Risolto '))->toBeTrue();

        $log = AuditLog::query()->where('action', 'feedback.status_changed')->sole();

        expect($this->report->status)->toBe(FeedbackStatus::Fixed)
            ->and($this->report->admin_notes)->toBe('Risolto')
            ->and($this->report->status_changed_at?->toDateTimeString())->toBe('2027-01-12 09:30:00')
            ->and($log->subject_id)->toBe($this->report->id)
            ->and($log->changes)->toBe(['status' => ['new', 'fixed']])
            ->and(json_encode($log->changes))->not->toContain('Marta')->not->toContain('Risolto');

        CarbonImmutable::setTestNow();
    });

    it('keeps the timestamp and does not audit when only the notes change', function () {
        $this->report->forceFill(['status' => FeedbackStatus::Seen, 'status_changed_at' => '2027-01-01 10:00:00'])->save();

        expect(app(ChangeFeedbackStatus::class)->handle($this->admin, $this->report, FeedbackStatus::Seen, 'nota'))->toBeFalse()
            ->and($this->report->admin_notes)->toBe('nota')
            ->and($this->report->status_changed_at?->toDateTimeString())->toBe('2027-01-01 10:00:00')
            ->and(AuditLog::query()->count())->toBe(0);

        app(ChangeFeedbackStatus::class)->handle($this->admin, $this->report, FeedbackStatus::Seen, '   ');
        expect($this->report->admin_notes)->toBeNull();
    });

    it('refuses long notes and non Super Admins', function () {
        expect(fn () => app(ChangeFeedbackStatus::class)->handle($this->admin, $this->report, FeedbackStatus::Fixed, str_repeat('x', 5001)))
            ->toThrow(ValidationException::class)
            ->and(fn () => app(ChangeFeedbackStatus::class)->handle(User::factory()->create(), $this->report, FeedbackStatus::Fixed, null))
            ->toThrow(AuthorizationException::class)
            ->and(fn () => app(ChangeFeedbackStatus::class)->handle(User::factory()->superAdmin()->blocked()->create(), $this->report, FeedbackStatus::Fixed, null))
            ->toThrow(AuthorizationException::class)
            ->and($this->report->fresh()->status)->toBe(FeedbackStatus::New);
    });
});

describe('DeleteFeedbackReport', function () {
    it('deletes the row and the screenshot, audited without personal data', function () {
        Storage::fake(FeedbackReport::DISK);
        Storage::disk(FeedbackReport::DISK)->put('feedback/a.webp', 'img');
        $this->report->forceFill(['screenshot_path' => 'feedback/a.webp'])->save();

        app(DeleteFeedbackReport::class)->handle($this->admin, $this->report);

        $log = AuditLog::query()->where('action', 'feedback.deleted')->sole();

        expect(FeedbackReport::query()->count())->toBe(0)
            ->and($log->changes)->toBe(['type' => 'bug', 'status' => 'new', 'had_screenshot' => true])
            ->and(json_encode($log->changes))->not->toContain('Marta');
        Storage::disk(FeedbackReport::DISK)->assertMissing('feedback/a.webp');
    });

    it('keeps the file when the transaction rolls back', function () {
        Storage::fake(FeedbackReport::DISK);
        Storage::disk(FeedbackReport::DISK)->put('feedback/a.webp', 'img');
        $this->report->forceFill(['screenshot_path' => 'feedback/a.webp'])->save();

        try {
            DB::transaction(function () {
                app(DeleteFeedbackReport::class)->handle($this->admin, $this->report);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }

        expect(FeedbackReport::query()->count())->toBe(1);
        Storage::disk(FeedbackReport::DISK)->assertExists('feedback/a.webp');
    });

    it('is for Super Admins only', function () {
        expect(fn () => app(DeleteFeedbackReport::class)->handle(User::factory()->create(), $this->report))
            ->toThrow(AuthorizationException::class)
            ->and(FeedbackReport::query()->count())->toBe(1);
    });
});
