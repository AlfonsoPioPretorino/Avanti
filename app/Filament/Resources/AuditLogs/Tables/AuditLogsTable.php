<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs\Tables;

use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Models\AuditLog;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AuditLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('actor'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('admin.audit.fields.created_at'))
                    ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::dateTime($state))
                    ->sortable(),
                TextColumn::make('actor.email')
                    ->label(__('admin.audit.fields.actor'))
                    ->description(fn (AuditLog $record): ?string => $record->actor?->full_name)
                    ->placeholder(__('admin.audit.system_actor'))
                    ->searchable(),
                TextColumn::make('action')
                    ->label(__('admin.audit.fields.action'))
                    ->formatStateUsing(fn (?string $state): string => AuditLogResource::actionLabel($state))
                    ->description(fn (AuditLog $record): string => $record->action)
                    ->badge(),
                TextColumn::make('subject_type')
                    ->label(__('admin.audit.fields.subject'))
                    ->formatStateUsing(fn (AuditLog $record): ?string => AuditLogResource::subjectLabel($record))
                    ->placeholder('—'),
                TextColumn::make('ip')
                    ->label(__('admin.audit.fields.ip'))
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label(__('admin.audit.fields.action'))
                    ->options(fn (): array => AuditLog::query()
                        ->distinct()
                        ->orderBy('action')
                        ->pluck('action')
                        ->mapWithKeys(fn (string $action): array => [$action => AuditLogResource::actionLabel($action)])
                        ->all()),
                SelectFilter::make('actor_user_id')
                    ->label(__('admin.audit.fields.actor'))
                    ->relationship('actor', 'email')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
