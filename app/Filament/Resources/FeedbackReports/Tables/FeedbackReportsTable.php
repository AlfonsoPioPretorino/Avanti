<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeedbackReports\Tables;

use App\Enums\FeedbackReporterRole;
use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Filament\Resources\FeedbackReports\Actions\FeedbackReportActions;
use App\Models\FeedbackReport;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class FeedbackReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('admin.feedback.fields.created_at'))
                    ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::dateTime($state))
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('admin.feedback.fields.type'))
                    ->formatStateUsing(fn (FeedbackType $state): string => $state->label())
                    ->badge()
                    ->color(fn (FeedbackType $state): string => self::typeColor($state)),
                TextColumn::make('status')
                    ->label(__('admin.feedback.fields.status'))
                    ->formatStateUsing(fn (FeedbackStatus $state): string => $state->label())
                    ->badge()
                    ->color(fn (FeedbackStatus $state): string => self::statusColor($state)),
                TextColumn::make('description')
                    ->label(__('admin.feedback.fields.description'))
                    ->formatStateUsing(fn (?string $state): string => Str::limit((string) $state, 80))
                    ->wrap(),
                TextColumn::make('reporter')
                    ->label(__('admin.feedback.fields.reporter'))
                    ->state(fn (FeedbackReport $record): string => filled($record->reporter_name) ? (string) $record->reporter_name : __('admin.feedback.guest'))
                    ->description(fn (FeedbackReport $record): ?string => $record->reporter_email),
                TextColumn::make('reporter_role')
                    ->label(__('admin.feedback.fields.role'))
                    ->formatStateUsing(fn (FeedbackReporterRole $state): string => $state->label()),
                TextColumn::make('page_path')
                    ->label(__('admin.feedback.fields.page'))
                    ->state(fn (FeedbackReport $record): ?string => self::path($record->page_url))
                    ->placeholder('—'),
                IconColumn::make('has_screenshot')
                    ->label(__('admin.feedback.fields.screenshot'))
                    ->state(fn (FeedbackReport $record): bool => filled($record->screenshot_path))
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.feedback.fields.status'))
                    ->options(collect(FeedbackStatus::cases())->mapWithKeys(fn (FeedbackStatus $status): array => [$status->value => $status->label()])->all()),
                SelectFilter::make('type')
                    ->label(__('admin.feedback.fields.type'))
                    ->options(collect(FeedbackType::cases())->mapWithKeys(fn (FeedbackType $type): array => [$type->value => $type->label()])->all()),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(FeedbackReportActions::all()),
            ]);
    }

    public static function statusColor(FeedbackStatus $status): string
    {
        return match ($status) {
            FeedbackStatus::New => 'warning',
            FeedbackStatus::Seen => 'info',
            FeedbackStatus::Fixed => 'success',
            FeedbackStatus::NotABug => 'gray',
        };
    }

    public static function typeColor(FeedbackType $type): string
    {
        return match ($type) {
            FeedbackType::Bug => 'danger',
            FeedbackType::Confusing => 'warning',
            FeedbackType::Idea => 'info',
        };
    }

    /** "/cerca?q=barbiere" → "/cerca" */
    public static function path(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : null;
    }
}
