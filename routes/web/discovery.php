<?php

declare(strict_types=1);

use App\Http\Controllers\PublicShopController;
use App\Http\Controllers\SitemapController;
use App\Livewire\Public\Search;
use Illuminate\Support\Facades\Route;

// Customer discovery (docs/01-PRODUCT-SPEC.md §4.2–4.3): public, no login needed.
Route::get('/cerca', Search::class)->name('search');
Route::get('/categorie/{category:slug}', Search::class)->name('categories.show');

// Public shop page. Not bound to the model on purpose: only publicly visible shops resolve (else 404),
// see PublicShopController. The QR code adds ?utm_source=qr, which is ignored.
Route::get('/s/{shop}', PublicShopController::class)
    ->where('shop', '[A-Za-z0-9\-]+')
    ->name('shops.show');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Dynamic (not public/robots.txt) so the Sitemap line is an absolute URL on the current domain.
Route::get('/robots.txt', fn () => response(
    implode("\n", [
        'User-agent: *',
        'Disallow: /gestione',
        'Disallow: /account',
        'Disallow: /admin',
        'Disallow: /livewire',
        '',
        'Sitemap: '.route('sitemap'),
        '',
    ]),
    200,
    ['Content-Type' => 'text/plain; charset=UTF-8'],
))->name('robots');
