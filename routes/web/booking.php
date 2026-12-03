<?php

declare(strict_types=1);

use App\Http\Controllers\Account\AppointmentIcsController;
use App\Http\Controllers\Booking\BookingConfirmedController;
use App\Livewire\Account\Appointments\AppointmentIndex;
use App\Livewire\Account\Appointments\AppointmentShow;
use App\Livewire\Booking\BookingWizard;
use Illuminate\Support\Facades\Route;

// Customer booking (docs/01-PRODUCT-SPEC.md §4.4): browsing is public, confirming needs a verified
// account (handled inside the wizard, which keeps the selection through login / registration).
Route::get('/prenota/{shop:slug}', BookingWizard::class)->name('booking.create');

Route::get('/prenota/{shop:slug}/fatto/{appointment:ulid}', BookingConfirmedController::class)
    ->middleware('auth')
    ->withoutScopedBindings() // Shop has no appointments() relation: the controller checks the shop itself.
    ->name('booking.confirmed');

// "I miei appuntamenti" (§4.5). Other users' appointments are 404 (AppointmentPolicy::viewAsCustomer).
Route::middleware(['auth', 'verified'])->prefix('account/appuntamenti')->name('account.appointments.')->group(function () {
    Route::get('/', AppointmentIndex::class)->name('index');
    Route::get('/{appointment:ulid}', AppointmentShow::class)->name('show');
});

Route::get('/account/appuntamenti/{appointment:ulid}/calendario.ics', AppointmentIcsController::class)
    ->middleware('auth')
    ->name('account.appointments.ics');
