<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeedbackReports\Actions;

use App\Actions\Feedback\ChangeFeedbackStatus;
use App\Actions\Feedback\DeleteFeedbackReport;
use App\Enums\FeedbackStatus;
use App\Filament\Resources\FeedbackReports\FeedbackReportResource;
use App\Models\FeedbackReport;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Record actions shared by the reports table and the view page. Each one is audited by its domain action.
 */
final class FeedbackReportActions
{
    /**
     * @return list<Action>
     */
    public static function all(bool $redirectAfterDelete = false): array
    {
        return [self::changeStatus(), self::delete($redirectAfterDelete)];
    }

    public static function changeStatus(): Action
    {
        return Action::make('changeStatus')
            ->label(__('admin.feedback.change_status.label'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->modalHeading(__('admin.feedback.change_status.heading'))
            ->fillForm(fn (FeedbackReport $record): array => [
                'status' => $record->status->value,
                'admin_notes' => $record->admin_notes,
            ])
            ->schema([
                Select::make('status')
                    ->label(__('admin.feedback.fields.status'))
                    ->options(collect(FeedbackStatus::cases())->mapWithKeys(fn (FeedbackStatus $status): array => [$status->value => $status->label()])->all())
                    ->required()
                    ->native(false),
                Textarea::make('admin_notes')
                    ->label(__('admin.feedback.fields.admin_notes'))
                    ->helperText(__('admin.feedback.change_status.notes_hint'))
                    ->maxLength(ChangeFeedbackStatus::NOTES_MAX)
                    ->rows(4),
            ])
            ->action(function (FeedbackReport $record, array $data): void {
                $status = FeedbackStatus::from((string) $data['status']);
                $notes = is_string($data['admin_notes'] ?? null) ? $data['admin_notes'] : null;

                try {
                    app(ChangeFeedbackStatus::class)->handle(self::admin(), $record, $status, $notes);
                } catch (ValidationException $e) {
                    $message = Arr::first(Arr::flatten($e->errors()));
                    Notification::make()->danger()->title(is_string($message) ? $message : '')->send();

                    return;
                }

                Notification::make()->success()->title(__('admin.feedback.change_status.done'))->send();
            });
    }

    public static function delete(bool $redirect = false): Action
    {
        return Action::make('deleteReport')
            ->label(__('admin.feedback.delete.label'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('admin.feedback.delete.heading'))
            ->modalDescription(__('admin.feedback.delete.description'))
            ->action(function (FeedbackReport $record, Action $action) use ($redirect): void {
                app(DeleteFeedbackReport::class)->handle(self::admin(), $record);

                Notification::make()->success()->title(__('admin.feedback.delete.done'))->send();

                if ($redirect) {
                    $action->redirect(FeedbackReportResource::getUrl('index'));
                }
            });
    }

    private static function admin(): User
    {
        $admin = auth()->user();
        abort_unless($admin instanceof User, 403);

        return $admin;
    }
}
