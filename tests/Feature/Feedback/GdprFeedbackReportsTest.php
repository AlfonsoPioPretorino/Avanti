<?php

declare(strict_types=1);

use App\Actions\Account\DeleteAccount;
use App\Actions\Account\ExportUserData;
use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Models\AuditLog;
use App\Models\FeedbackReport;
use App\Models\User;

it('unlinks the reports and wipes name and email when the account is deleted', function () {
    $user = User::factory()->create(['email' => 'giulia@example.com']);
    $mine = FeedbackReport::factory()->fromUser($user)->create(['reporter_name' => 'Giulia Bianchi']);
    $other = FeedbackReport::factory()->fromUser()->create(['reporter_name' => 'Luca']);

    expect(app(DeleteAccount::class)->handle($user))->toBeTrue();

    $mine->refresh();
    $other->refresh();

    expect($mine->user_id)->toBeNull()
        ->and($mine->reporter_name)->toBeNull()
        ->and($mine->reporter_email)->toBeNull()
        ->and($mine->description)->not->toBe('')
        ->and($other->user_id)->not->toBeNull()
        ->and($other->reporter_name)->toBe('Luca')
        ->and(AuditLog::query()->where('action', 'account.deleted')->sole()->changes['feedback_reports'])->toBe(1);
});

it('exports the user’s reports without trail, status or notes', function () {
    $user = User::factory()->create();
    $report = FeedbackReport::factory()->fromUser($user)->status(FeedbackStatus::Fixed)->create([
        'type' => FeedbackType::Confusing,
        'admin_notes' => 'NOTA-INTERNA',
        'created_at' => '2027-01-12 09:30:00',
    ]);
    FeedbackReport::factory()->fromUser()->create();

    $data = app(ExportUserData::class)->handle($user);

    expect($data['format_version'])->toBe(3)
        ->and($data['feedback_reports'])->toBe([[
            'id' => $report->ulid,
            'type' => 'confusing',
            'type_label' => FeedbackType::Confusing->label(),
            'description' => $report->description,
            'page_url' => '/cerca?q=barbiere',
            'created_at' => '2027-01-12T09:30:00+00:00',
        ]])
        ->and(json_encode($data))->not->toContain('NOTA-INTERNA')->not->toContain('r1a2b3c4d5e6f7g8');
});

it('explains the reports on the privacy page', function () {
    $this->get('/privacy')->assertOk()
        ->assertSee(__('legal.privacy.feedback.title'))
        ->assertSee('180 giorni');
});
