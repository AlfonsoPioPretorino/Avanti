<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Actions;

use App\Actions\Admin\BlockUser;
use App\Actions\Admin\DeleteUser;
use App\Actions\Admin\ResendVerificationEmail;
use App\Actions\Admin\UnblockUser;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Record actions shared by the users table and the view page. Refusals from the domain actions
 * (ValidationException) are shown as danger notifications; each success is audited by the action.
 */
final class UserActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [
            self::block(),
            self::unblock(),
            self::resendVerification(),
            self::delete(),
        ];
    }

    public static function block(): Action
    {
        return Action::make('block')
            ->label(__('admin.users.block.label'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('admin.users.block.heading'))
            ->modalDescription(__('admin.users.block.description'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('admin.users.block.reason'))
                    ->helperText(__('admin.users.block.reason_helper'))
                    ->maxLength(BlockUser::REASON_MAX)
                    ->rows(3),
            ])
            ->visible(fn (User $record): bool => ! $record->trashed() && ! $record->isBlocked() && ! $record->is(auth()->user()))
            ->action(function (User $record, array $data): void {
                $reason = $data['reason'] ?? null;

                self::run(
                    fn () => app(BlockUser::class)->handle($record, self::admin(), is_string($reason) ? $reason : null),
                    __('admin.users.block.done'),
                );
            });
    }

    public static function unblock(): Action
    {
        return Action::make('unblock')
            ->label(__('admin.users.unblock.label'))
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('admin.users.unblock.heading'))
            ->modalDescription(__('admin.users.unblock.description'))
            ->visible(fn (User $record): bool => ! $record->trashed() && $record->isBlocked())
            ->action(fn (User $record) => self::run(
                fn () => app(UnblockUser::class)->handle($record),
                __('admin.users.unblock.done'),
            ));
    }

    public static function resendVerification(): Action
    {
        return Action::make('resendVerification')
            ->label(__('admin.users.resend_verification.label'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('admin.users.resend_verification.heading'))
            ->modalDescription(__('admin.users.resend_verification.description'))
            ->visible(fn (User $record): bool => ! $record->trashed() && ! $record->hasVerifiedEmail())
            ->action(fn (User $record) => self::run(
                fn () => app(ResendVerificationEmail::class)->handle($record),
                __('admin.users.resend_verification.done'),
            ));
    }

    public static function delete(): Action
    {
        return Action::make('gdprDelete')
            ->label(__('admin.users.delete.label'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('admin.users.delete.heading'))
            ->modalDescription(__('admin.users.delete.description'))
            ->modalSubmitActionLabel(__('admin.users.delete.label'))
            ->schema([
                TextInput::make('confirmation')
                    ->label(__('admin.users.delete.confirm'))
                    ->required()
                    ->autocomplete('off')
                    ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_string($value) || trim($value) !== __('admin.users.delete.confirm_word')) {
                            $fail(__('admin.users.delete.confirm_mismatch'));
                        }
                    }]),
            ])
            ->visible(fn (User $record): bool => ! $record->trashed() && ! $record->is(auth()->user()))
            ->action(fn (User $record) => self::run(
                fn () => app(DeleteUser::class)->handle($record, self::admin()),
                __('admin.users.delete.done'),
                __('admin.users.delete.refused'),
            ));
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
    private static function run(Closure $callback, string $success, ?string $failureTitle = null): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            $message = Arr::first(Arr::flatten($e->errors()));

            Notification::make()
                ->danger()
                ->title($failureTitle ?? (is_string($message) ? $message : ''))
                ->body($failureTitle !== null && is_string($message) ? $message : null)
                ->send();

            return;
        }

        Notification::make()->success()->title($success)->send();
    }
}
