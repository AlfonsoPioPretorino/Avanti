<?php

declare(strict_types=1);

use App\Livewire\Onboarding\NewShop;
use Illuminate\Support\Facades\Route;

// Shop sign-up (docs/01-PRODUCT-SPEC.md §4.6). Registered before the `/gestione/{shop:slug}` group,
// so "nuovo" never reaches the shop routes (it is also a reserved slug, see ShopSlug::RESERVED).
// Shop creation itself is rate-limited per user in App\Actions\Onboarding\CreateShop.
Route::get('/gestione/nuovo', NewShop::class)
    ->middleware(['auth', 'verified'])
    ->name('shops.create');
