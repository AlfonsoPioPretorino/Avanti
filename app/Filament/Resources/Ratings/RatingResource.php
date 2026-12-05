<?php

declare(strict_types=1);

namespace App\Filament\Resources\Ratings;

use App\Filament\Resources\Ratings\Pages\ListRatings;
use App\Filament\Resources\Ratings\Pages\ViewRating;
use App\Filament\Resources\Ratings\Schemas\RatingInfolist;
use App\Filament\Resources\Ratings\Tables\RatingsTable;
use App\Models\ShopRating;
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
 * Super Admin moderation of shop ratings (docs/09-RATINGS.md §6): list with filters (reported, hidden,
 * shop, stars), view with the reports, actions Nascondi / Ripristina (reason required) and "Segnalazioni
 * gestite". Ratings are never created or edited here; every action is audited by App\Actions\Rating\*.
 */
class RatingResource extends Resource
{
    protected static ?string $model = ShopRating::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?string $recordTitleAttribute = 'ulid';

    protected static ?int $navigationSort = 3;

    /** Abilities available from the panel (everything else is denied). */
    private const array ALLOWED_ABILITIES = ['viewAny', 'view'];

    public static function getModelLabel(): string
    {
        return __('admin.ratings.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.ratings.plural');
    }

    /** Open reports, as a navigation badge. */
    public static function getNavigationBadge(): ?string
    {
        $open = ShopRating::query()->withoutGlobalScopes()->whereHas('openReports')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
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
     * @return Builder<ShopRating>
     */
    public static function getEloquentQuery(): Builder
    {
        return ShopRating::query()->withoutGlobalScopes();
    }

    public static function canGloballySearch(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return RatingInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RatingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRatings::route('/'),
            'view' => ViewRating::route('/{record}'),
        ];
    }
}
