<?php

declare(strict_types=1);

use App\Livewire\Shop\Ratings\RatingIndex;
use Illuminate\Support\Facades\Route;

// Ratings of the shop, owner only (docs/09-RATINGS.md §6): replies and reports.
Route::get('/valutazioni', RatingIndex::class)->name('ratings.index');
