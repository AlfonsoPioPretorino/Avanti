<?php

declare(strict_types=1);

use App\Livewire\Shop\Onboarding\Wizard;
use Illuminate\Support\Facades\Route;

// Onboarding wizard (owner only), step in `?passo=1…8`.
Route::get('/configurazione', Wizard::class)->name('onboarding');
