<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Settings;

use App\Domain\Branding\ShopQrCode;
use Illuminate\Contracts\View\View;

/**
 * QR code preview and downloads. Any member may use it (staff often print the poster), so it needs
 * only `view`; the downloads themselves are served by App\Http\Controllers\Shop\QrCodeController.
 */
final class QrCode extends SettingsPage
{
    protected function ability(): string
    {
        return 'view';
    }

    public function render(): View
    {
        $qr = app(ShopQrCode::class);

        return $this->page('livewire.shop.settings.qr-code', __('settings.tabs.qr'), [
            'qrPreview' => $qr->pngDataUri($this->shop, 480),
            'qrUrl' => $qr->url($this->shop),
            'formats' => ShopQrCode::FORMATS,
        ]);
    }
}
