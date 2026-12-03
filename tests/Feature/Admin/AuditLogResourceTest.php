<?php

declare(strict_types=1);

use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create(['first_name' => 'Ada', 'last_name' => 'Rossi', 'email' => 'ada@avanti.test']);
    $this->actingAs($this->admin);
});

it('lists entries with Rome-local dates, actor and action', function () {
    // 2026-07-01 10:15 UTC = 12:15 in Rome (CEST).
    CarbonImmutable::setTestNow('2026-07-01 10:15:00');
    $category = Category::factory()->create();
    AuditLog::factory()->for($this->admin, 'actor')->create([
        'action' => 'category.updated',
        'subject_type' => $category->getMorphClass(),
        'subject_id' => $category->id,
        'ip' => '203.0.113.7',
    ]);
    CarbonImmutable::setTestNow();

    $this->get('/admin/audit-logs')
        ->assertOk()
        ->assertSee('01/07/2026 12:15')
        ->assertSee('ada@avanti.test')
        ->assertSee('Categoria modificata')
        ->assertSee('Category #'.$category->id)
        ->assertSee('203.0.113.7');
});

it('filters by action and actor', function () {
    $other = User::factory()->superAdmin()->create();
    $mine = AuditLog::factory()->for($this->admin, 'actor')->create(['action' => 'category.created']);
    $theirs = AuditLog::factory()->for($other, 'actor')->create(['action' => 'category.deleted']);

    Livewire::test(ListAuditLogs::class)
        ->assertCanSeeTableRecords([$mine, $theirs])
        ->filterTable('action', 'category.deleted')
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$mine])
        ->resetTableFilters()
        ->filterTable('actor_user_id', $this->admin->id)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);
});

it('shows the changes as pretty JSON on the view page', function () {
    $log = AuditLog::factory()->for($this->admin, 'actor')->create([
        'changes' => ['name' => ['Medico', 'Medico di base']],
    ]);

    $this->get(AuditLogResource::getUrl('view', ['record' => $log]))
        ->assertOk()
        ->assertSee('<pre', escape: false)
        ->assertSee('Medico di base');

    Livewire::test(ViewAuditLog::class, ['record' => $log->getRouteKey()])->assertOk();
});

it('is read-only', function () {
    $log = AuditLog::factory()->create();

    expect(AuditLogResource::canCreate())->toBeFalse()
        ->and(AuditLogResource::canEdit($log))->toBeFalse()
        ->and(AuditLogResource::canDelete($log))->toBeFalse()
        ->and(AuditLogResource::canDeleteAny())->toBeFalse();

    $this->get('/admin/audit-logs/create')->assertNotFound();
    $this->get('/admin/audit-logs/'.$log->id.'/edit')->assertNotFound();
});

it('shows "Sistema" for console entries without an actor', function () {
    $log = AuditLog::factory()->system()->create(['action' => 'user.super_admin_granted']);

    $this->get(AuditLogResource::getUrl('view', ['record' => $log]))
        ->assertOk()
        ->assertSee('Sistema')
        ->assertSee('Super Admin concesso');
});
