<?php

declare(strict_types=1);

use App\Http\Controllers\StaffInvitationController;
use Illuminate\Support\Facades\Route;

// Staff invitations: public (guests see how to log in / register), link signed and valid 7 days.
// The signature is verified in the controller to show an Italian error page instead of a bare 403.
Route::get('/invito/{member}/{token}', [StaffInvitationController::class, 'show'])
    ->whereNumber('member')
    ->name('invitations.show');

Route::post('/invito/{member}/{token}', [StaffInvitationController::class, 'accept'])
    ->whereNumber('member')
    ->middleware(['auth', 'throttle:10,1'])
    ->name('invitations.accept');
