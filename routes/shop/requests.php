<?php

declare(strict_types=1);

use App\Livewire\Shop\Requests\RequestIndex;
use Illuminate\Support\Facades\Route;

// Online requests waiting for confirmation, paginated with quick answers (docs/01-PRODUCT-SPEC.md §4.7).
Route::get('/richieste', RequestIndex::class)->name('requests.index');
