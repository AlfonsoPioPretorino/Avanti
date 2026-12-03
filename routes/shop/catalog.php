<?php

declare(strict_types=1);

use App\Livewire\Shop\Services\EditService;
use App\Livewire\Shop\Services\ServiceIndex;
use App\Livewire\Shop\Staff\CreateStaffMember;
use App\Livewire\Shop\Staff\EditStaffMember;
use App\Livewire\Shop\Staff\StaffIndex;
use Illuminate\Support\Facades\Route;

/*
| Services and staff (Phase 2). Child bindings are scoped to the {shop}: a service or member of
| another shop gives 404 even before the policies run (Shop::services() / Shop::members()).
*/

Route::scopeBindings()->group(function (): void {
    Route::get('/servizi', ServiceIndex::class)->name('services.index');
    Route::get('/servizi/nuovo', EditService::class)->name('services.create');
    Route::get('/servizi/{service}/modifica', EditService::class)->name('services.edit');

    Route::get('/staff', StaffIndex::class)->name('staff.index');
    Route::get('/staff/nuovo', CreateStaffMember::class)->name('staff.create');
    Route::get('/staff/{member}/modifica', EditStaffMember::class)->name('staff.edit');
});
