<?php

declare(strict_types=1);

use App\Http\Controllers\Account\AccountDataController;
use App\Http\Controllers\Account\SwitchToCustomerAreaController;
use App\Livewire\Account\Favourites;
use Illuminate\Support\Facades\Route;

// Customer area: favourites and GDPR (docs/01-PRODUCT-SPEC.md §4.10). Export and deletion re-check the
// password and are throttled per user inside AccountDataController (errors shown on the form, no 429 page).
Route::middleware('auth')->prefix('account')->name('account.')->group(function () {
    Route::get('/preferiti', Favourites::class)->name('favourites');
    Route::get('/area-clienti', SwitchToCustomerAreaController::class)->name('switch-to-customer');
    Route::view('/privacy', 'account.privacy')->name('privacy');
    Route::post('/privacy/esporta', [AccountDataController::class, 'export'])->name('export');
    Route::delete('/privacy/account', [AccountDataController::class, 'destroy'])->name('destroy');
});
