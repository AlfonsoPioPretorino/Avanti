<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shops\Tables;

use App\Enums\ShopStatus;
use App\Filament\Resources\Shops\Actions\ShopActions;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShopsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'owners.user']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.shops.fields.name'))
                    ->description(fn (Shop $record): string => $record->slug)
                    ->searchable(['name', 'slug'])
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label(__('admin.shops.fields.category')),
                TextColumn::make('city')
                    ->label(__('admin.shops.fields.city'))
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('admin.shops.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (ShopStatus $state): string => $state->label())
                    ->color(fn (ShopStatus $state): string => self::statusColor($state)),
                IconColumn::make('is_published')
                    ->label(__('admin.shops.fields.is_published'))
                    ->boolean(),
                TextColumn::make('owners_names')
                    ->label(__('admin.shops.fields.owners'))
                    ->state(fn (Shop $record): string => $record->owners
                        ->map(fn (ShopMember $member): string => $member->user !== null ? $member->user->full_name : $member->display_name)
                        ->implode(', '))
                    ->placeholder(__('admin.shops.no_owner'))
                    // Search by owner email (and name) through the active owner memberships.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'owners.user',
                        fn (Builder $users) => $users->where(fn (Builder $match) => $match
                            ->where('email', 'like', '%'.addcslashes($search, '%_\\').'%')
                            ->orWhereRaw("concat(first_name, ' ', last_name) like ?", ['%'.addcslashes($search, '%_\\').'%'])),
                    )),
                TextColumn::make('created_at')
                    ->label(__('admin.shops.fields.created_at'))
                    ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::date($state))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admin.shops.fields.status'))
                    ->options(collect(ShopStatus::cases())->mapWithKeys(fn (ShopStatus $status): array => [$status->value => $status->label()])->all()),
                SelectFilter::make('category_id')
                    ->label(__('admin.shops.fields.category'))
                    ->relationship('category', 'name')
                    ->preload(),
                TernaryFilter::make('is_published')
                    ->label(__('admin.shops.fields.is_published')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn (Shop $record): bool => ! $record->trashed()),
                ActionGroup::make(ShopActions::all()),
            ]);
    }

    public static function statusColor(ShopStatus $status): string
    {
        return match ($status) {
            ShopStatus::Active => 'success',
            ShopStatus::Draft => 'gray',
            ShopStatus::Suspended => 'danger',
        };
    }
}
