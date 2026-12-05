<?php

declare(strict_types=1);

use App\Http\Controllers\Ratings\RatingUnsubscribeController;
use App\Livewire\Account\Ratings;
use App\Livewire\Public\RateShop;
use Illuminate\Support\Facades\Route;

// Shop ratings (docs/09-RATINGS.md). The form resolves the shop itself: only public shops (else 404).
Route::get('/s/{shop}/valuta', RateShop::class)
    ->where('shop', '[A-Za-z0-9\-]+')
    ->middleware(['auth', 'verified'])
    ->name('ratings.create');

Route::get('/account/valutazioni', Ratings::class)
    ->middleware('auth')
    ->name('account.ratings');

// One-click opt-out from the rating e-mails (signed link in the footer, no login needed).
Route::middleware('signed')->group(function () {
    Route::get('/notifiche/valutazioni/{user}', [RatingUnsubscribeController::class, 'show'])
        ->whereNumber('user')
        ->name('ratings.unsubscribe');
    Route::post('/notifiche/valutazioni/{user}', [RatingUnsubscribeController::class, 'store'])
        ->whereNumber('user')
        ->name('ratings.unsubscribe.store');
});
