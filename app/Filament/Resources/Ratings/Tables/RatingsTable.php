<?php

declare(strict_types=1);

namespace App\Filament\Resources\Ratings\Tables;

use App\Enums\RatingStatus;
use App\Filament\Resources\Ratings\Actions\RatingActions;
use App\Models\ShopRating;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class RatingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['shop:id,name,deleted_at', 'user:id,first_name,last_name,email,deleted_at'])
                ->withCount('openReports'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('shop.name')
                    ->label(__('admin.ratings.fields.shop'))
                    ->searchable(),
                TextColumn::make('user.email')
                    ->label(__('admin.ratings.fields.author'))
                    ->description(fn (ShopRating $record): string => (string) $record->user?->full_name),
                TextColumn::make('stars')
                    ->label(__('admin.ratings.fields.stars'))
                    ->formatStateUsing(fn (int $state): string => str_repeat('★', $state).str_repeat('☆', 5 - $state))
                    ->sortable(),
                TextColumn::make('body')
                    ->label(__('admin.ratings.fields.body'))
                    ->formatStateUsing(fn (?string $state): string => Str::limit((string) $state, 80))
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('status')
                    ->label(__('admin.ratings.fields.status'))
                    ->formatStateUsing(fn (RatingStatus $state): string => $state->label())
                    ->badge()
                    ->color(fn (RatingStatus $state): string => $state === RatingStatus::Hidden ? 'danger' : 'success'),
                TextColumn::make('open_reports_count')
                    ->label(__('admin.ratings.fields.open_reports'))
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('admin.ratings.fields.created_at'))
                    ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::date($state))
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('reported')
                    ->label(__('admin.ratings.filters.reported'))
                    ->trueLabel(__('admin.ratings.filters.only_reported'))
                    ->falseLabel(__('admin.ratings.filters.not_reported'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('openReports'),
                        false: fn (Builder $query) => $query->whereDoesntHave('openReports'),
                    ),
                SelectFilter::make('status')
                    ->label(__('admin.ratings.fields.status'))
                    ->options(collect(RatingStatus::cases())->mapWithKeys(fn (RatingStatus $status): array => [$status->value => $status->label()])->all()),
                SelectFilter::make('shop_id')
                    ->label(__('admin.ratings.fields.shop'))
                    ->relationship('shop', 'name')
                    ->searchable(),
                SelectFilter::make('stars')
                    ->label(__('admin.ratings.fields.stars'))
                    ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5']),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(RatingActions::all()),
            ]);
    }
}
