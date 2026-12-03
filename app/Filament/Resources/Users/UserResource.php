<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\Schemas\UserInfolist;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Super Admin users (docs/01-PRODUCT-SPEC.md §4.9): list, view, block / unblock, resend the email
 * verification, GDPR delete. Read-only otherwise: accounts are created by registration, profile data
 * and passwords are changed by the users themselves, Super Admin rights by `avanti:make-super-admin`.
 * Every action is audited individually (no bulk actions).
 *
 * Same gate as the shops resource: non-blocked Super Admins only (User::canAccessPanel), re-checked
 * here; the actions themselves live in App\Actions\Admin.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'email';

    protected static ?int $navigationSort = 2;

    /** Abilities available from the panel (everything else is denied). */
    private const array ALLOWED_ABILITIES = ['viewAny', 'view'];

    public static function getModelLabel(): string
    {
        return __('admin.users.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.users.plural');
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $user = auth()->user();
        $ability = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);

        if (! $user instanceof User || ! $user->is_super_admin || $user->isBlocked() || ! in_array($ability, self::ALLOWED_ABILITIES, true)) {
            return Response::deny();
        }

        return Response::allow();
    }

    /**
     * Deleted (anonymised) accounts stay reachable on the view page.
     *
     * @return Builder<User>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return User::query()->withTrashed();
    }

    /**
     * Global search would expose emails in the top bar for every page: not needed here.
     */
    public static function canGloballySearch(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return UserInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
        ];
    }
}
