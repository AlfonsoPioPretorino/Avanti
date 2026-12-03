<?php

declare(strict_types=1);

use App\Livewire\Shop\Dashboard;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Shop dashboard routes
|--------------------------------------------------------------------------
|
| Loaded from bootstrap/app.php with prefix `/gestione/{shop:slug}`, name prefix `shop.` and
| middleware web + auth + verified + shop.member. Route names in English, URL segments in Italian.
| Every new route is exercised by tests/Feature/Tenancy/TenantIsolationTest.php: if it has a new
| route parameter, extend the resolver there.
|
*/

Route::get('/', Dashboard::class)->name('dashboard');

// One file per area (routes/shop/*.php) so features can be added independently.
foreach (glob(__DIR__.'/shop/*.php') ?: [] as $file) {
    require $file;
}
