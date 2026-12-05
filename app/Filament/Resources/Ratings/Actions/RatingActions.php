<?php

declare(strict_types=1);

namespace App\Filament\Resources\Ratings\Actions;

use App\Actions\Rating\HideRating;
use App\Actions\Rating\ResolveRatingReports;
use App\Actions\Rating\RestoreRating;
use App\Domain\Ratings\RatingRules;
use App\Models\ShopRating;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Record actions shared by the ratings table and the view page. Each one is audited by its domain action.
 */
final class RatingActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [self::hide(), self::restore(), self::dismissReports()];
    }

    public static function hide(): Action
    {
        return Action::make('hide')
            ->label(__('admin.ratings.hide.label'))
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('danger')
            ->modalHeading(__('admin.ratings.hide.heading'))
            ->modalDescription(__('admin.ratings.hide.description'))
            ->schema([self::reasonField()])
            ->visible(fn (ShopRating $record): bool => $record->isPublished())
            ->action(fn (ShopRating $record, array $data) => self::run(
                fn () => app(HideRating::class)->handle(self::admin(), $record, $data['reason'] ?? null),
                __('admin.ratings.hide.done'),
            ));
    }

    public static function restore(): Action
    {
        return Action::make('restore')
            ->label(__('admin.ratings.restore.label'))
            ->icon(Heroicon::OutlinedEye)
            ->color('success')
            ->modalHeading(__('admin.ratings.restore.heading'))
            ->modalDescription(__('admin.ratings.restore.description'))
            ->schema([self::reasonField()])
            ->visible(fn (ShopRating $record): bool => $record->isHidden())
            ->action(fn (ShopRating $record, array $data) => self::run(
                fn () => app(RestoreRating::class)->handle(self::admin(), $record, $data['reason'] ?? null),
                __('admin.ratings.restore.done'),
            ));
    }

    public static function dismissReports(): Action
    {
        return Action::make('dismissReports')
            ->label(__('admin.ratings.dismiss.label'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('admin.ratings.dismiss.heading'))
            ->modalDescription(__('admin.ratings.dismiss.description'))
            ->visible(fn (ShopRating $record): bool => $record->isPublished() && $record->openReports()->exists())
            ->action(fn (ShopRating $record) => self::run(
                fn () => app(ResolveRatingReports::class)->handle(self::admin(), $record),
                __('admin.ratings.dismiss.done'),
            ));
    }

    private static function reasonField(): Textarea
    {
        return Textarea::make('reason')
            ->label(__('admin.ratings.reason'))
            ->required()
            ->maxLength(RatingRules::HIDE_REASON_MAX)
            ->rows(3);
    }

    private static function admin(): User
    {
        $admin = auth()->user();
        abort_unless($admin instanceof User, 403);

        return $admin;
    }

    /**
     * @param  Closure(): mixed  $callback
     */
    private static function run(Closure $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            $message = Arr::first(Arr::flatten($e->errors()));
            Notification::make()->danger()->title(is_string($message) ? $message : '')->send();

            return;
        }

        Notification::make()->success()->title($success)->send();
    }
}
