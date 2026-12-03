<?php

declare(strict_types=1);

namespace App\Filament\Resources\Categories\Tables;

use App\Domain\Audit\AuditLogger;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->afterReordering(function (array $order): void {
                app(AuditLogger::class)->log('category.reordered', changes: ['order' => array_map('intval', $order)]);
            })
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.categories.fields.name'))
                    ->searchable(),
                TextColumn::make('slug')
                    ->label(__('admin.categories.fields.slug'))
                    ->searchable(),
                IconColumn::make('is_health')
                    ->label(__('admin.categories.fields.is_health'))
                    ->boolean(),
                TextColumn::make('sort_order')
                    ->label(__('admin.categories.fields.sort_order'))
                    ->numeric(),
            ])
            ->recordActions([
                EditAction::make(),
                // after() runs only if the delete succeeded; the in-memory model still holds its attributes.
                DeleteAction::make()
                    ->before(function (DeleteAction $action, Category $record): void {
                        if ($record->isInUse()) {
                            Notification::make()->danger()->title(__('admin.categories.delete_blocked'))->send();
                            $action->cancel();
                        }
                    })
                    ->after(fn (Category $record) => app(AuditLogger::class)->log('category.deleted', $record, AuditLogger::snapshot($record))),
            ]);
    }
}
