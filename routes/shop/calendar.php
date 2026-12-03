<?php

declare(strict_types=1);

use App\Livewire\Shop\Calendar\CalendarPage;
use Illuminate\Support\Facades\Route;

// Shop calendar (Phase 3). `?nuovo=1` opens the manual booking dialog, `?data=Y-m-d` a given day.
Route::get('/calendario', CalendarPage::class)->name('calendar.index');
