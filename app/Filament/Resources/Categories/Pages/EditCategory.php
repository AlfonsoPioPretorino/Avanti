<?php

declare(strict_types=1);

namespace App\Filament\Resources\Categories\Pages;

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
        $diff = AuditLogger::diff($this->getRecord());

        if ($diff !== []) {
            app(AuditLogger::class)->log('category.updated', $this->getRecord(), $diff);
        }
    }
}
