<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeedbackReports;

use App\Enums\FeedbackStatus;
use App\Filament\Resources\FeedbackReports\Pages\ListFeedbackReports;
use App\Filament\Resources\FeedbackReports\Pages\ViewFeedbackReport;
use App\Filament\Resources\FeedbackReports\Schemas\FeedbackReportInfolist;
use App\Filament\Resources\FeedbackReports\Tables\FeedbackReportsTable;
use App\Models\FeedbackReport;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Pilot feedback reports "Segnalazioni" (docs/10-PILOT-FEEDBACK.md §7), Super Admins only: list with filters,
 * view with context, screenshot and the merged trail timeline, actions "Cambia stato" and "Elimina" (audited by
 * App\Actions\Feedback\*). Reports are never created or edited here; opening a `new` report marks it `seen`.
 */
class FeedbackReportResource extends Resource
{
    protected static ?string $model = FeedbackReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static ?string $recordTitleAttribute = 'ulid';

    protected static ?int $navigationSort = 4;

    /** Abilities available from the panel (everything else is denied: changes go through the record actions). */
    private const array ALLOWED_ABILITIES = ['viewAny', 'view'];

    public static function getModelLabel(): string
    {
        return __('admin.feedback.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.feedback.plural');
    }

    /** New (not yet opened) reports: the only signal, there is no notification e-mail. */
    public static function getNavigationBadge(): ?string
    {
        $new = FeedbackReport::query()->where('status', FeedbackStatus::New->value)->count();

        return $new > 0 ? (string) $new : null;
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

    public static function canGloballySearch(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return FeedbackReportInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FeedbackReportsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeedbackReports::route('/'),
            'view' => ViewFeedbackReport::route('/{record}'),
        ];
    }
}
