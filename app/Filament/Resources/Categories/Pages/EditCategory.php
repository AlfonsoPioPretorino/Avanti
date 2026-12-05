<?php

declare(strict_types=1);

namespace App\Filament\Resources\Categories\Pages;

use App\Actions\Rating\ClearHealthRatingTexts;
use App\Domain\Audit\AuditLogger;
use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Category $record): void {
                    if ($record->isInUse()) {
                        Notification::make()->danger()->title(__('admin.categories.delete_blocked'))->send();
                        $action->cancel();
                    }
                })
                ->after(fn (Model $record) => app(AuditLogger::class)->log('category.deleted', $record, AuditLogger::snapshot($record))),
        ];
    }

    protected function afterSave(): void
    {
        /** @var Category $category */
        $category = $this->getRecord();
        $diff = AuditLogger::diff($category);

        // Now a health category: its shops' ratings keep the stars only (docs/09-RATINGS.md §3).
        if (isset($diff['is_health']) && $category->is_health) {
            app(ClearHealthRatingTexts::class)->handle($category->shops()->withTrashed()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        }

        if ($diff !== []) {
            app(AuditLogger::class)->log('category.updated', $this->getRecord(), $diff);
        }
    }
}
