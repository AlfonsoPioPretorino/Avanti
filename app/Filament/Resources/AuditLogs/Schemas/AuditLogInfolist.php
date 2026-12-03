<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs\Schemas;

use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Models\AuditLog;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class AuditLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('created_at')
                    ->label(__('admin.audit.fields.created_at'))
                    ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::dateTime($state)),
                TextEntry::make('action')
                    ->label(__('admin.audit.fields.action'))
                    ->formatStateUsing(fn (?string $state): string => AuditLogResource::actionLabel($state).' ('.$state.')'),
                TextEntry::make('actor.email')
                    ->label(__('admin.audit.fields.actor'))
                    // Only rendered when the actor exists (null state → "Sistema" placeholder).
                    ->formatStateUsing(fn (string $state, AuditLog $record): string => trim($record->actor->full_name.' <'.$state.'>'))
                    ->placeholder(__('admin.audit.system_actor')),
                TextEntry::make('subject_type')
                    ->label(__('admin.audit.fields.subject'))
                    ->formatStateUsing(fn (AuditLog $record): ?string => AuditLogResource::subjectLabel($record))
                    ->placeholder('—'),
                TextEntry::make('impersonated_shop_id')
                    ->label(__('admin.audit.fields.impersonated_shop'))
                    ->placeholder('—'),
                TextEntry::make('ip')
                    ->label(__('admin.audit.fields.ip'))
                    ->placeholder('—'),
                TextEntry::make('user_agent')
                    ->label(__('admin.audit.fields.user_agent'))
                    ->placeholder('—')
                    ->columnSpanFull(),
                // CodeEntry would need phiki/phiki (not installed): render escaped, pretty-printed JSON instead.
                TextEntry::make('changes_json')
                    ->label(__('admin.audit.fields.changes'))
                    ->state(fn (AuditLog $record): ?HtmlString => self::prettyJson($record->changes))
                    ->placeholder(__('admin.audit.no_changes'))
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @param  array<string, mixed>|null  $changes
     */
    public static function prettyJson(?array $changes): ?HtmlString
    {
        if ($changes === null || $changes === []) {
            return null;
        }

        $json = (string) json_encode($changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new HtmlString('<pre style="white-space: pre; overflow-x: auto; font-family: var(--mono-font-family), ui-monospace, monospace; font-size: 0.75rem;">'.e($json).'</pre>');
    }
}
