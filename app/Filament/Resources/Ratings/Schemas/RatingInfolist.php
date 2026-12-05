<?php

declare(strict_types=1);

namespace App\Filament\Resources\Ratings\Schemas;

use App\Enums\RatingReportReason;
use App\Enums\RatingStatus;
use App\Models\ShopRating;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RatingInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $date = fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::dateTime($state);

        return $schema
            ->components([
                Section::make(__('admin.ratings.sections.rating'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('shop.name')->label(__('admin.ratings.fields.shop')),
                        TextEntry::make('user.email')
                            ->label(__('admin.ratings.fields.author'))
                            ->formatStateUsing(fn (string $state, ShopRating $record): string => trim($record->user?->full_name.' <'.$state.'>')),
                        TextEntry::make('stars')
                            ->label(__('admin.ratings.fields.stars'))
                            ->formatStateUsing(fn (int $state): string => str_repeat('★', $state).str_repeat('☆', 5 - $state).' ('.$state.')'),
                        TextEntry::make('status')
                            ->label(__('admin.ratings.fields.status'))
                            ->formatStateUsing(fn (RatingStatus $state): string => $state->label())
                            ->badge()
                            ->color(fn (RatingStatus $state): string => $state === RatingStatus::Hidden ? 'danger' : 'success'),
                        TextEntry::make('visited_at')->label(__('admin.ratings.fields.visited_at'))->formatStateUsing($date),
                        TextEntry::make('created_at')->label(__('admin.ratings.fields.created_at'))->formatStateUsing($date),
                        TextEntry::make('edited_at')->label(__('admin.ratings.fields.edited_at'))->formatStateUsing($date)->placeholder('—'),
                        TextEntry::make('body')->label(__('admin.ratings.fields.body'))->placeholder('—')->columnSpanFull(),
                        TextEntry::make('hidden_reason')->label(__('admin.ratings.fields.hidden_reason'))->placeholder('—'),
                        TextEntry::make('hiddenBy.email')->label(__('admin.ratings.fields.hidden_by'))->placeholder('—'),
                    ]),
                Section::make(__('admin.ratings.sections.reply'))
                    ->schema([
                        TextEntry::make('reply_body')->label(__('admin.ratings.fields.reply'))->placeholder('—'),
                        TextEntry::make('replied_at')->label(__('admin.ratings.fields.replied_at'))->formatStateUsing($date)->placeholder('—'),
                    ]),
                Section::make(__('admin.ratings.sections.reports'))
                    ->schema([
                        RepeatableEntry::make('reports')
                            ->hiddenLabel()
                            ->columns(4)
                            ->placeholder(__('admin.ratings.no_reports'))
                            ->schema([
                                TextEntry::make('reason')->label(__('admin.ratings.fields.reason'))
                                    ->formatStateUsing(fn (RatingReportReason $state): string => $state->label()),
                                TextEntry::make('note')->label(__('admin.ratings.fields.note'))->placeholder('—'),
                                TextEntry::make('reporter.email')->label(__('admin.ratings.fields.reporter'))->placeholder('—'),
                                TextEntry::make('resolved_at')->label(__('admin.ratings.fields.resolved_at'))
                                    ->formatStateUsing($date)
                                    ->placeholder(__('admin.ratings.open')),
                            ]),
                    ]),
            ]);
    }
}
