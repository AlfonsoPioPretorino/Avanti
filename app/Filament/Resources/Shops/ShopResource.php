<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shops;

use App\Filament\Resources\Shops\Pages\EditShop;
use App\Filament\Resources\Shops\Pages\ListShops;
use App\Filament\Resources\Shops\Pages\ViewShop;
use App\Filament\Resources\Shops\Schemas\ShopForm;
use App\Filament\Resources\Shops\Schemas\ShopInfolist;
use App\Filament\Resources\Shops\Tables\ShopsTable;
use App\Models\Shop;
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
 * Super Admin shops (docs/01-PRODUCT-SPEC.md §4.9): list/filter, view, edit the basic profile, suspend /
 * reactivate, assign owner, soft delete / restore and impersonate. Every change is audited individually
 * (no bulk actions). Shops are created by owners through onboarding, never here; no force delete in MVP.
 *
 * Authorization does not go through ShopPolicy (which is about shop members and has no Super Admin
 * bypass on purpose): the panel itself is restricted to non-blocked Super Admins (User::canAccessPanel),
 * and this resource re-checks it and denies the abilities that are out of scope.
 */
class ShopResource extends Resource
{
    protected static ?string $model = Shop::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    /** Abilities never available from the panel. */
    private const array DENIED_ABILITIES = ['create', 'forceDelete', 'forceDeleteAny', 'deleteAny', 'restoreAny', 'reorder', 'replicate'];

    public static function getModelLabel(): string
    {
        return __('admin.shops.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.shops.plural');
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $user = auth()->user();
        $ability = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);

        if (! $user instanceof User || ! $user->is_super_admin || $user->isBlocked() || in_array($ability, self::DENIED_ABILITIES, true)) {
            return Response::deny();
        }

        return Response::allow();
    }

    /**
     * Soft-deleted shops stay reachable on the view page (to restore them).
     *
     * @return Builder<Shop>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return Shop::query()->withTrashed();
    }

    public static function form(Schema $schema): Schema
    {
        return ShopForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ShopInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ShopsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShops::route('/'),
            'view' => ViewShop::route('/{record}'),
            'edit' => EditShop::route('/{record}/edit'),
        ];
    }
}
