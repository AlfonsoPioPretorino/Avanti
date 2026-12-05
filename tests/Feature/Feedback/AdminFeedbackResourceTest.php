<?php

declare(strict_types=1);

use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Filament\Resources\FeedbackReports\FeedbackReportResource;
use App\Filament\Resources\FeedbackReports\Pages\ListFeedbackReports;
use App\Filament\Resources\FeedbackReports\Pages\ViewFeedbackReport;
use App\Models\AuditLog;
use App\Models\FeedbackReport;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->report = FeedbackReport::factory()->create(['reporter_name' => 'Marta']);
});

it('is for active Super Admins only', function () {
    $owner = ShopMember::factory()->owner()->create()->user;

    foreach ([User::factory()->create(), $owner, User::factory()->superAdmin()->blocked()->create()] as $user) {
        $this->actingAs($user)->get('/admin/feedback-reports')->assertForbidden();
        $this->actingAs($user)->get('/admin/feedback-reports/'.$this->report->ulid)->assertForbidden();
    }

    expect($this->report->fresh()->status)->toBe(FeedbackStatus::New);

    auth()->logout();
    $this->get('/admin/feedback-reports')->assertRedirect('/admin/login');

    $this->actingAs($this->admin)->get('/admin/feedback-reports')->assertOk()->assertSee('Segnalazioni')->assertSee('Marta');
});

it('has no create or edit pages', function () {
    expect(Route::has('filament.admin.resources.feedback-reports.index'))->toBeTrue()
        ->and(Route::has('filament.admin.resources.feedback-reports.view'))->toBeTrue()
        ->and(Route::has('filament.admin.resources.feedback-reports.create'))->toBeFalse()
        ->and(Route::has('filament.admin.resources.feedback-reports.edit'))->toBeFalse();
});

it('shows the number of new reports as navigation badge', function () {
    FeedbackReport::factory()->count(2)->create();
    FeedbackReport::factory()->status(FeedbackStatus::Seen)->create();
    FeedbackReport::factory()->status(FeedbackStatus::Fixed)->create();

    expect(FeedbackReportResource::getNavigationBadge())->toBe('3')
        ->and(FeedbackReportResource::getNavigationBadgeColor())->toBe('warning');

    FeedbackReport::query()->update(['status' => FeedbackStatus::Seen->value]);

    expect(FeedbackReportResource::getNavigationBadge())->toBeNull();
});

it('lists newest first with guest fallback and filters by status and type', function () {
    $this->actingAs($this->admin);
    $old = FeedbackReport::factory()->create(['created_at' => CarbonImmutable::now()->subDays(3), 'reporter_name' => null]);
    $idea = FeedbackReport::factory()->status(FeedbackStatus::Fixed)->create(['type' => FeedbackType::Idea]);

    Livewire::test(ListFeedbackReports::class)
        ->assertCanSeeTableRecords([$idea, $this->report, $old], inOrder: true)
        ->assertSee('Ospite')
        ->filterTable('status', FeedbackStatus::Fixed->value)
        ->assertCanSeeTableRecords([$idea])
        ->assertCanNotSeeTableRecords([$this->report, $old])
        ->resetTableFilters()
        ->filterTable('type', FeedbackType::Bug->value)
        ->assertCanSeeTableRecords([$this->report, $old])
        ->assertCanNotSeeTableRecords([$idea]);
});

it('opening a new report marks it seen (audited) and shows the merged trail', function () {
    $this->actingAs($this->admin)
        ->get('/admin/feedback-reports/'.$this->report->ulid)
        ->assertOk()
        ->assertSee('Ho premuto')
        ->assertSee('GET /cerca → 200 · search')
        ->assertSee('r1a2b3c4d5e6f7g8')
        ->assertSee('clic button · wire:searchArea')
        ->assertSee(__('admin.feedback.no_screenshot'));

    $report = $this->report->fresh();
    $log = AuditLog::query()->where('action', 'feedback.status_changed')->sole();

    expect($report->status)->toBe(FeedbackStatus::Seen)
        ->and($report->status_changed_at)->not->toBeNull()
        ->and($log->changes)->toBe(['status' => ['new', 'seen']])
        ->and($log->actor_user_id)->toBe($this->admin->id);

    // A second visit changes nothing.
    $this->get('/admin/feedback-reports/'.$this->report->ulid)->assertOk();
    expect(AuditLog::query()->where('action', 'feedback.status_changed')->count())->toBe(1);
});

it('says when the user did not attach the trail and links the screenshot', function () {
    $report = FeedbackReport::factory()->withoutTrail()->status(FeedbackStatus::Fixed)->create(['screenshot_path' => 'feedback/x.webp']);

    $this->actingAs($this->admin)
        ->get('/admin/feedback-reports/'.$report->ulid)
        ->assertOk()
        ->assertSee('L’utente non ha allegato le ultime azioni', escape: false)
        ->assertSee(route('admin.feedback.screenshot', $report), escape: false);

    expect($report->fresh()->status)->toBe(FeedbackStatus::Fixed);
});

it('changes the status with notes from the view page', function () {
    $this->actingAs($this->admin);

    Livewire::test(ViewFeedbackReport::class, ['record' => $this->report->ulid])
        ->callAction('changeStatus', ['status' => FeedbackStatus::Fixed->value, 'admin_notes' => '  Corretto nel commit abc  '])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin.feedback.change_status.done'));

    $report = $this->report->fresh();

    expect($report->status)->toBe(FeedbackStatus::Fixed)
        ->and($report->admin_notes)->toBe('Corretto nel commit abc')
        ->and(AuditLog::query()->where('action', 'feedback.status_changed')->pluck('changes')->all())
        ->toBe([['status' => ['new', 'seen']], ['status' => ['seen', 'fixed']]]);
});

it('changes the status from the table and validates the notes length', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListFeedbackReports::class)
        ->callTableAction('changeStatus', $this->report, ['status' => FeedbackStatus::NotABug->value, 'admin_notes' => str_repeat('x', 5001)])
        ->assertHasTableActionErrors(['admin_notes' => 'max']);

    Livewire::test(ListFeedbackReports::class)
        ->callTableAction('changeStatus', $this->report, ['status' => FeedbackStatus::NotABug->value, 'admin_notes' => ''])
        ->assertHasNoTableActionErrors();

    expect($this->report->fresh()->status)->toBe(FeedbackStatus::NotABug);
});

it('deletes a report with its screenshot from the view page', function () {
    Storage::fake(FeedbackReport::DISK);
    Storage::disk(FeedbackReport::DISK)->put('feedback/shot.webp', 'img');
    $this->report->forceFill(['screenshot_path' => 'feedback/shot.webp'])->save();
    $this->actingAs($this->admin);

    Livewire::test(ViewFeedbackReport::class, ['record' => $this->report->ulid])
        ->callAction('deleteReport')
        ->assertNotified(__('admin.feedback.delete.done'))
        ->assertRedirect(FeedbackReportResource::getUrl('index'));

    expect(FeedbackReport::query()->whereKey($this->report->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'feedback.deleted')->exists())->toBeTrue();
    Storage::disk(FeedbackReport::DISK)->assertMissing('feedback/shot.webp');
});
