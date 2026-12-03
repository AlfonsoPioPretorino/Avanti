<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shops\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Tenancy\AssignShopOwner;
use App\Domain\Tenancy\Impersonation;
use App\Domain\Tenancy\ShopSuspension;
use App\Models\Shop;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Exists;

/**
 * Record actions shared by the shops table and the view page. Each one is audited individually.
 */
final class ShopActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [
            self::impersonate(),
            self::suspend(),
            self::reactivate(),
            self::assignOwner(),
            self::delete(),
            self::restore(),
        ];
    }

    public static function impersonate(): Action
    {
        return Action::make('impersonate')
            ->label(__('admin.shops.impersonation.label'))
            ->icon(Heroicon::OutlinedEye)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading(__('admin.shops.impersonation.heading'))
            ->modalDescription(__('admin.shops.impersonation.description', ['minutes' => Impersonation::TTL_MINUTES]))
            ->visible(fn (Shop $record): bool => ! $record->trashed())
            ->action(function (Shop $record, Action $action): void {
                $admin = auth()->user();
                abort_unless($admin instanceof User, 403);

                app(Impersonation::class)->start($admin, $record);

                $action->redirect(route('shop.dashboard', $record), navigate: false);
            });
    }

    public static function suspend(): Action
    {
        return Action::make('suspend')
            ->label(__('admin.shops.suspend.label'))
            ->icon(Heroicon::OutlinedPauseCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('admin.shops.suspend.heading'))
            ->modalDescription(__('admin.shops.suspend.description'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('admin.shops.suspend.reason'))
                    ->helperText(__('admin.shops.suspend.reason_helper'))
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->visible(fn (Shop $record): bool => ! $record->trashed() && ! $record->isSuspended())
            ->action(function (Shop $record, array $data): void {
                $reason = $data['reason'] ?? null;
                app(ShopSuspension::class)->suspend($record, is_string($reason) ? $reason : null);

                Notification::make()->success()->title(__('admin.shops.suspend.done'))->send();
            });
    }

    public static function reactivate(): Action
    {
        return Action::make('reactivate')
            ->label(__('admin.shops.reactivate.label'))
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('admin.shops.reactivate.heading'))
            ->modalDescription(__('admin.shops.reactivate.description'))
            ->visible(fn (Shop $record): bool => ! $record->trashed() && $record->isSuspended())
            ->action(function (Shop $record): void {
                app(ShopSuspension::class)->reactivate($record);

                Notification::make()->success()->title(__('admin.shops.reactivate.done'))->send();
            });
    }

    public static function assignOwner(): Action
    {
        return Action::make('assignOwner')
            ->label(__('admin.shops.assign_owner.label'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('gray')
            ->schema([
                Select::make('user_id')
                    ->label(__('admin.shops.assign_owner.user'))
                    ->helperText(__('admin.shops.assign_owner.user_helper'))
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => self::searchVerifiedUsers($search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => self::userLabel(User::query()->find($value)))
                    // Only verified, non-blocked accounts (AssignShopOwner re-checks it).
                    ->exists('users', 'id', fn (Exists $rule): Exists => $rule->whereNotNull('email_verified_at')->whereNull('blocked_at')->whereNull('deleted_at'))
                    ->validationMessages(['exists' => __('admin.shops.assign_owner.not_verified')]),
            ])
            ->visible(fn (Shop $record): bool => ! $record->trashed())
            ->action(function (Shop $record, array $data): void {
                $user = User::query()->findOrFail($data['user_id']);
                $result = app(AssignShopOwner::class)->handle($record, $user);

                app(AuditLogger::class)->log('shop.owner_assigned', $record, array_filter([
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'member_id' => $result['member']->id,
                    'membership' => $result['created'] ? 'created' : 'promoted',
                    'previous' => $result['previous'],
                ], fn (mixed $value): bool => $value !== null));

                Notification::make()->success()->title(__('admin.shops.assign_owner.done'))->send();
            });
    }

    public static function delete(): DeleteAction
    {
        return DeleteAction::make()
            ->modalHeading(__('admin.shops.delete.heading'))
            ->modalDescription(__('admin.shops.delete.description'))
            ->after(fn (Shop $record) => app(AuditLogger::class)->log('shop.deleted', $record, [
                'name' => $record->name,
                'slug' => $record->slug,
                'status' => $record->status->value,
            ]));
    }

    public static function restore(): RestoreAction
    {
        return RestoreAction::make()
            ->after(fn (Shop $record) => app(AuditLogger::class)->log('shop.restored', $record, [
                'name' => $record->name,
                'slug' => $record->slug,
            ]));
    }

    /**
     * Verified, non-blocked users matching the email or name (max 20).
     *
     * @return array<int, string>
     */
    public static function searchVerifiedUsers(string $search): array
    {
        $term = '%'.addcslashes(trim($search), '%_\\').'%';

        return User::query()
            ->whereNotNull('email_verified_at')
            ->whereNull('blocked_at')
            ->where(fn (Builder $query) => $query
                ->where('email', 'like', $term)
                ->orWhere('first_name', 'like', $term)
                ->orWhere('last_name', 'like', $term)
                ->orWhereRaw("concat(first_name, ' ', last_name) like ?", [$term]))
            ->orderBy('email')
            ->limit(20)
            ->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => (string) self::userLabel($user)])
            ->all();
    }

    private static function userLabel(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $name = trim($user->full_name);

        return $name === '' ? $user->email : $name.' <'.$user->email.'>';
    }
}
