<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shops\Schemas;

use App\Enums\ShopRole;
use App\Enums\ShopStatus;
use App\Filament\Resources\Shops\Tables\ShopsTable;
use App\Models\Shop;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ShopInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('admin.shops.sections.profile'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label(__('admin.shops.fields.name')),
                        TextEntry::make('slug')->label(__('admin.shops.fields.slug')),
                        TextEntry::make('category.name')->label(__('admin.shops.fields.category')),
                        TextEntry::make('status')
                            ->label(__('admin.shops.fields.status'))
                            ->badge()
                            ->formatStateUsing(fn (ShopStatus $state): string => $state->label())
                            ->color(fn (ShopStatus $state): string => ShopsTable::statusColor($state)),
                        IconEntry::make('is_published')->label(__('admin.shops.fields.is_published'))->boolean(),
                        TextEntry::make('plan_code')->label(__('admin.shops.fields.plan_code')),
                        TextEntry::make('created_at')
                            ->label(__('admin.shops.fields.created_at'))
                            ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::dateTime($state)),
                        TextEntry::make('deleted_at')
                            ->label(__('admin.shops.fields.deleted_at'))
                            ->formatStateUsing(fn (?CarbonInterface $state): string => $state === null ? '' : DateFormat::dateTime($state))
                            ->visible(fn (Shop $record): bool => $record->trashed()),
                        TextEntry::make('description')
                            ->label(__('admin.shops.fields.description'))
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make(__('admin.shops.sections.contacts'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('phone')->label(__('admin.shops.fields.phone'))->placeholder('—'),
                        TextEntry::make('email')->label(__('admin.shops.fields.email'))->placeholder('—'),
                        TextEntry::make('website')->label(__('admin.shops.fields.website'))->placeholder('—'),
                        TextEntry::make('address_line')->label(__('admin.shops.fields.address_line'))->placeholder('—'),
                        TextEntry::make('postal_code')->label(__('admin.shops.fields.postal_code'))->placeholder('—'),
                        TextEntry::make('city')
                            ->label(__('admin.shops.fields.city'))
                            ->state(fn (Shop $record): ?string => $record->city === null ? null : trim($record->city.' '.($record->province !== null ? '('.$record->province.')' : '')))
                            ->placeholder('—'),
                    ]),
                Section::make(__('admin.shops.sections.business'))
                    ->columns(3)
                    ->collapsed()
                    ->schema([
                        TextEntry::make('legal_name')->label(__('admin.shops.fields.legal_name'))->placeholder('—'),
                        TextEntry::make('vat_number')->label(__('admin.shops.fields.vat_number'))->placeholder('—'),
                        TextEntry::make('tax_code')->label(__('admin.shops.fields.tax_code'))->placeholder('—'),
                        TextEntry::make('pec')->label(__('admin.shops.fields.pec'))->placeholder('—'),
                        TextEntry::make('sdi_code')->label(__('admin.shops.fields.sdi_code'))->placeholder('—'),
                    ]),
                Section::make(__('admin.shops.sections.booking'))
                    ->columns(3)
                    ->collapsed()
                    ->schema(self::bookingEntries()),
                Section::make(__('admin.shops.sections.members'))
                    ->schema([
                        RepeatableEntry::make('members')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('display_name')->label(__('admin.shops.fields.member_name')),
                                TextEntry::make('role')
                                    ->label(__('admin.shops.fields.member_role'))
                                    ->badge()
                                    ->formatStateUsing(fn (ShopRole $state): string => $state->label()),
                                TextEntry::make('user.email')->label(__('admin.shops.fields.member_email'))->placeholder('—'),
                                IconEntry::make('is_active')->label(__('admin.shops.fields.member_active'))->boolean(),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return list<TextEntry>
     */
    private static function bookingEntries(): array
    {
        $entries = [];

        foreach (['auto_confirm', 'cancellation_notice_hours', 'booking_horizon_days', 'min_lead_time_minutes', 'slot_interval_minutes', 'max_future_bookings_per_customer', 'auto_complete_after_hours'] as $key) {
            $entries[] = TextEntry::make('booking_'.$key)
                ->label(__('admin.shops.fields.'.$key))
                ->state(function (Shop $record) use ($key): string {
                    $value = $record->booking_settings->toArray()[$key];

                    return match (true) {
                        $value === null => __('admin.shops.off'),
                        is_bool($value) => $value ? __('admin.shops.yes') : __('admin.shops.no'),
                        default => (string) $value,
                    };
                });
        }

        return $entries;
    }
}
