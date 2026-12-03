<?php

declare(strict_types=1);

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.categories.fields.name'))
                    ->required()
                    ->maxLength(100)
                    ->live(onBlur: true)
                    // Fill the slug from the name until the admin edits the slug by hand.
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $old, ?string $state): void {
                        if (($get('slug') ?? '') !== Str::slug((string) $old)) {
                            return;
                        }

                        $set('slug', Str::slug((string) $state));
                    }),
                TextInput::make('slug')
                    ->label(__('admin.categories.fields.slug'))
                    ->helperText(__('admin.categories.fields.slug_helper'))
                    ->required()
                    ->maxLength(100)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->unique(ignoreRecord: true),
                TextInput::make('icon')
                    ->label(__('admin.categories.fields.icon'))
                    ->helperText(__('admin.categories.fields.icon_helper'))
                    ->maxLength(100)
                    ->nullable(),
                TextInput::make('sort_order')
                    ->label(__('admin.categories.fields.sort_order'))
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
                Toggle::make('is_health')
                    ->label(__('admin.categories.fields.is_health'))
                    ->helperText(__('admin.categories.fields.is_health_helper'))
                    ->default(false)
                    ->columnSpanFull(),
            ]);
    }
}
