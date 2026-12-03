<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Filament\Resources\AuditLogs\Schemas\AuditLogInfolist;
use App\Filament\Resources\AuditLogs\Tables\AuditLogsTable;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only view of the append-only audit trail: list + view, no create/edit/delete.
 */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $recordTitleAttribute = 'action';

    protected static ?int $navigationSort = 90;

    public static function getModelLabel(): string
    {
        return __('admin.audit.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.audit.plural');
    }

    public static function getNavigationGroup(): string
    {
        return __('admin.nav.system');
    }

    /** Human label for an action key; unknown keys are shown as-is. */
    public static function actionLabel(?string $action): string
    {
        if ($action === null) {
            return '';
        }

        // Action keys contain dots ("category.updated"), so read the array instead of a dotted key.
        $labels = __('admin.audit.actions');
        $label = is_array($labels) ? ($labels[$action] ?? null) : null;

        return is_string($label) ? $label : $action;
    }

    /** "Category #3" style label for the polymorphic subject. */
    public static function subjectLabel(AuditLog $log): ?string
    {
        if ($log->subject_type === null) {
            return null;
        }

        return class_basename($log->subject_type).' #'.$log->subject_id;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return AuditLogInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AuditLogsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
            'view' => ViewAuditLog::route('/{record}'),
        ];
    }
}
