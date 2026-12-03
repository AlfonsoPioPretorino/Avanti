<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shops\Schemas;

use App\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Basic profile only (same fields and rules as the owner's profile settings). Status, publication,
 * plan and slug are not editable here: status has dedicated actions, the slug is printed on QR codes.
 */
class ShopForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('admin.shops.sections.profile'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('admin.shops.fields.name'))
                            ->required()
                            ->maxLength(120),
                        Select::make('category_id')
                            ->label(__('admin.shops.fields.category'))
                            ->options(fn (): array => Category::query()->ordered()->pluck('name', 'id')->all())
                            ->required(),
                        Textarea::make('description')
                            ->label(__('admin.shops.fields.description'))
                            ->maxLength(2000)
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('admin.shops.sections.contacts'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('phone')
                            ->label(__('admin.shops.fields.phone'))
                            ->tel()
                            ->maxLength(30)
                            ->rule('phone:INTERNATIONAL,IT'),
                        TextInput::make('email')
                            ->label(__('admin.shops.fields.email'))
                            ->email()
                            ->maxLength(255),
                        TextInput::make('website')
                            ->label(__('admin.shops.fields.website'))
                            ->maxLength(255),
                        TextInput::make('address_line')
                            ->label(__('admin.shops.fields.address_line'))
                            ->maxLength(255),
                        TextInput::make('postal_code')
                            ->label(__('admin.shops.fields.postal_code'))
                            ->regex('/^\d{5}$/'),
                        TextInput::make('city')
                            ->label(__('admin.shops.fields.city'))
                            ->maxLength(120),
                        TextInput::make('province')
                            ->label(__('admin.shops.fields.province'))
                            ->regex('/^[A-Za-z]{2}$/')
                            ->maxLength(2),
                    ]),
            ]);
    }
}
