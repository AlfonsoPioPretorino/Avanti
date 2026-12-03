<?php

declare(strict_types=1);

use App\Livewire\Shop\Hours\Closures;
use App\Livewire\Shop\Hours\OpeningHours;
use App\Livewire\Shop\Hours\StaffTimeOff;
use App\Livewire\Shop\Hours\StaffWorkingHours;
use Illuminate\Support\Facades\Route;

// Opening hours, closures, staff working hours and time off (docs/01-PRODUCT-SPEC.md §4.7).
Route::get('/orari', OpeningHours::class)->name('hours.index');
Route::get('/chiusure', Closures::class)->name('closures.index');

// {member} is resolved through $shop->members(): a member of another shop is a 404.
Route::scopeBindings()->group(function (): void {
    Route::get('/staff/{member}/orari', StaffWorkingHours::class)->name('staff.hours');
    Route::get('/staff/{member}/assenze', StaffTimeOff::class)->name('staff.time-off');
});
