<?php

declare(strict_types=1);

use App\Livewire\Shop\Analytics\AnalyticsPage;
use Illuminate\Support\Facades\Route;

// Customer analytics, owner only (docs/01-PRODUCT-SPEC.md §4.7 "Statistiche").
Route::get('/statistiche', AnalyticsPage::class)->name('analytics.index');
