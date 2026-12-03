<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shops\Pages;

use App\Actions\Shop\UpdateShopProfile;
use App\Domain\Audit\AuditLogger;
use App\Filament\Resources\Shops\ShopResource;
use App\Models\Shop;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Basic profile only, saved through the same action as the owner's settings (normalisation included);
 * audited as `shop.updated` with the diff.
 */
class EditShop extends EditRecord
{
    protected static string $resource = ShopResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);

        /** @var Shop $shop */
        $shop = $this->getRecord();
        abort_if($shop->trashed(), 404);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Shop $record */
        return app(UpdateShopProfile::class)->handle($record, $data);
    }

    protected function afterSave(): void
    {
        $diff = AuditLogger::diff($this->getRecord());

        if ($diff !== []) {
            app(AuditLogger::class)->log('shop.updated', $this->getRecord(), $diff);
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
