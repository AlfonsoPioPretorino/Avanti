<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\Actions\UserActions;
use App\Models\User;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['memberships' => fn (Builder $members) => $members->where('is_active', true)]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('avatar_path')
                    ->label(__('admin.users.fields.avatar'))
                    ->disk('public')
                    ->circular()
                    ->imageSize(32),
                TextColumn::make('full_name')
                    ->label(__('admin.users.fields.name'))
                    ->description(fn (User $record): string => $record->email)
                    // Name and email, also "Nome Cognome" as typed.
                    ->searchable(query: fn (Builder $query, string $search): Builder => self::search($query, $search)),
                IconColumn::make('email_verified_at')
                    ->label(__('admin.users.fields.verified'))
                    ->state(fn (User $record): bool => $record->email_verified_at !== null)
                    ->boolean(),
                IconColumn::make('is_super_admin')
                    ->label(__('admin.users.fields.is_super_admin'))
                    ->boolean()
                    ->falseIcon(null),
                TextColumn::make('blocked_at')
                    ->label(__('admin.users.fields.blocked_at'))
                    ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::date($state))
                    ->badge()
                    ->color('danger')
                    ->placeholder('—'),
                TextColumn::make('memberships_count')
                    ->label(__('admin.users.fields.memberships_count'))
                    ->numeric(),
                TextColumn::make('created_at')
                    ->label(__('admin.users.fields.created_at'))
                    ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::date($state))
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_super_admin')
                    ->label(__('admin.users.filters.super_admin')),
                TernaryFilter::make('blocked')
                    ->label(__('admin.users.filters.blocked'))
                    ->trueLabel(__('admin.users.filters.only_blocked'))
                    ->falseLabel(__('admin.users.filters.only_unblocked'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('blocked_at'),
                        false: fn (Builder $query) => $query->whereNull('blocked_at'),
                    ),
                TernaryFilter::make('unverified')
                    ->label(__('admin.users.filters.unverified'))
                    ->trueLabel(__('admin.users.filters.only_unverified'))
                    ->falseLabel(__('admin.users.filters.only_verified'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('email_verified_at'),
                        false: fn (Builder $query) => $query->whereNotNull('email_verified_at'),
                    ),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(UserActions::all()),
            ]);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private static function search(Builder $query, string $search): Builder
    {
        $term = '%'.addcslashes(trim($search), '%_\\').'%';

        return $query->where(fn (Builder $match) => $match
            ->where('email', 'like', $term)
            ->orWhere('first_name', 'like', $term)
            ->orWhere('last_name', 'like', $term)
            ->orWhereRaw("concat(first_name, ' ', last_name) like ?", [$term]));
    }
}
