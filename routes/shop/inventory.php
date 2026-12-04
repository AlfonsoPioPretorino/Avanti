<?php

declare(strict_types=1);

use App\Domain\Features\Features;
use App\Livewire\Shop\Inventory\EditProduct;
use App\Livewire\Shop\Inventory\NewSale;
use App\Livewire\Shop\Inventory\ProductIndex;
use App\Livewire\Shop\Inventory\SaleIndex;
use App\Livewire\Shop\Inventory\ShowProduct;
use App\Livewire\Shop\Inventory\ShowSale;
use Illuminate\Support\Facades\Route;

/*
| Inventory & product sales (roadmap "Later" 2). Behind the per-shop feature switch: 404 for shops
| whose plan lacks `inventory` (Features). {product} and {sale} are bound by ulid and scoped to the
| {shop} through Shop::products() / Shop::sales(): another shop's record gives 404 before the policy.
*/

Route::middleware('shop.feature:'.Features::INVENTORY)->scopeBindings()->group(function (): void {
    Route::get('/magazzino', ProductIndex::class)->name('inventory.index');
    Route::get('/magazzino/nuovo', EditProduct::class)->name('inventory.create');
    Route::get('/magazzino/{product}', ShowProduct::class)->name('inventory.show');
    Route::get('/magazzino/{product}/modifica', EditProduct::class)->name('inventory.edit');

    Route::get('/vendite', SaleIndex::class)->name('sales.index');
    Route::get('/vendite/nuova', NewSale::class)->name('sales.create');
    Route::get('/vendite/{sale}', ShowSale::class)->name('sales.show');
});
