<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\StopImpersonationController;
use Illuminate\Support\Facades\Route;

// Super Admin impersonation (started from the Filament shops resource; see App\Domain\Tenancy\Impersonation).
Route::middleware('auth')
    ->post('/admin/impersonazione/termina', StopImpersonationController::class)
    ->name('admin.impersonation.stop');
