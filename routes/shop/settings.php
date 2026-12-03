<?php

declare(strict_types=1);

use App\Domain\Branding\ShopQrCode;
use App\Http\Controllers\Shop\QrCodeController;
use App\Livewire\Shop\Settings\Booking;
use App\Livewire\Shop\Settings\Branding;
use App\Livewire\Shop\Settings\BusinessData;
use App\Livewire\Shop\Settings\Profile;
use App\Livewire\Shop\Settings\QrCode;
use App\Livewire\Shop\Settings\SocialLinks;
use Illuminate\Support\Facades\Route;

// Shop settings (owner only) and QR code (any member). Required by routes/shop.php inside the
// `/gestione/{shop:slug}` group, names prefixed with `shop.`.

Route::prefix('impostazioni')->name('settings.')->group(function () {
    Route::get('/profilo', Profile::class)->name('profile');
    Route::get('/dati-aziendali', BusinessData::class)->name('business');
    Route::get('/social', SocialLinks::class)->name('social');
    Route::get('/prenotazioni', Booking::class)->name('booking');
    Route::get('/aspetto', Branding::class)->name('branding');
});

Route::get('/qr-code', QrCode::class)->name('qr.index');
Route::get('/qr-code/{format}', QrCodeController::class)
    ->whereIn('format', ShopQrCode::FORMATS)
    ->name('qr.download');
