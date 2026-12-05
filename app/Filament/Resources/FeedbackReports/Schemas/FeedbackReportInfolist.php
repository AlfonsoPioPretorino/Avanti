<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeedbackReports\Schemas;

use App\Enums\FeedbackReporterRole;
use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Filament\Resources\FeedbackReports\Tables\FeedbackReportsTable;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class FeedbackReportInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $date = fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::dateTime($state);

        return $schema
            ->columns(1)
            ->components([
                Section::make(__('admin.feedback.sections.report'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('type')
                            ->label(__('admin.feedback.fields.type'))
                            ->formatStateUsing(fn (FeedbackType $state): string => $state->label())
                            ->badge()
                            ->color(fn (FeedbackType $state): string => FeedbackReportsTable::typeColor($state)),
                        TextEntry::make('status')
                            ->label(__('admin.feedback.fields.status'))
                            ->formatStateUsing(fn (FeedbackStatus $state): string => $state->label())
                            ->badge()
                            ->color(fn (FeedbackStatus $state): string => FeedbackReportsTable::statusColor($state)),
                        TextEntry::make('description')
                            ->label(__('admin.feedback.fields.description'))
                            ->columnSpanFull()
                            ->extraAttributes(['style' => 'white-space: pre-line']),
                        TextEntry::make('reporter_name')->label(__('admin.feedback.fields.reporter_name'))->placeholder(__('admin.feedback.guest')),
                        TextEntry::make('reporter_email')->label(__('admin.feedback.fields.reporter_email'))->placeholder('—'),
                        TextEntry::make('user.email')->label(__('admin.feedback.fields.user'))->placeholder('—'),
                        TextEntry::make('reporter_role')
                            ->label(__('admin.feedback.fields.role'))
                            ->formatStateUsing(fn (FeedbackReporterRole $state): string => $state->label()),
                        TextEntry::make('shop.name')->label(__('admin.feedback.fields.shop'))->placeholder('—'),
                        TextEntry::make('page_url')->label(__('admin.feedback.fields.page_url'))->placeholder('—'),
                        TextEntry::make('created_at')->label(__('admin.feedback.fields.created_at'))->formatStateUsing($date),
                        TextEntry::make('status_changed_at')->label(__('admin.feedback.fields.status_changed_at'))->formatStateUsing($date)->placeholder('—'),
                        TextEntry::make('admin_notes')
                            ->label(__('admin.feedback.fields.admin_notes'))
                            ->placeholder('—')
                            ->columnSpanFull()
                            ->extraAttributes(['style' => 'white-space: pre-line']),
                    ]),
                Section::make(__('admin.feedback.sections.device'))
                    ->columns(2)
                    ->collapsible()
                    ->schema([
                        TextEntry::make('user_agent')->label(__('admin.feedback.fields.user_agent'))->placeholder('—')->columnSpanFull(),
                        TextEntry::make('viewport')->label(__('admin.feedback.fields.viewport'))->placeholder('—'),
                        TextEntry::make('language')->label(__('admin.feedback.fields.language'))->placeholder('—'),
                        TextEntry::make('app_version')->label(__('admin.feedback.fields.app_version'))->placeholder('—'),
                    ]),
                Section::make(__('admin.feedback.sections.screenshot'))
                    ->collapsible()
                    ->schema([
                        ViewEntry::make('screenshot_path')
                            ->hiddenLabel()
                            ->view('filament.feedback.screenshot'),
                    ]),
                Section::make(__('admin.feedback.sections.trail'))
                    ->description(__('admin.feedback.trail.hint'))
                    ->schema([
                        ViewEntry::make('trail')
                            ->hiddenLabel()
                            ->view('filament.feedback.trail'),
                    ]),
            ]);
    }
}
