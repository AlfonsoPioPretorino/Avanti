<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\FeedbackScreenshotController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

Route::get('/', HomeController::class)->name('home');

// Auth routes (login, register, password reset, email verification, profile/password updates)
// are registered by Fortify with Italian paths: see config/fortify.php.

Route::middleware('auth')->prefix('account')->name('account.')->group(function () {
    Route::view('/profilo', 'account.profile')->name('profile');
    Route::view('/password', 'account.password')->name('password');
});

// Pilot feedback screenshots (docs/10-PILOT-FEEDBACK.md §7): private disk, active Super Admins only.
// Not under a Filament resource path (/admin/feedback-reports), so it never collides with the panel's routes.
Route::middleware('auth')->get('/admin/feedback/{feedbackReport:ulid}/screenshot', FeedbackScreenshotController::class)
    ->name('admin.feedback.screenshot');

Route::view('/termini', 'legal.terms')->name('legal.terms');
Route::view('/privacy', 'legal.privacy')->name('legal.privacy');

if (app()->environment('local', 'testing')) {
    // Components showcase for eyeballing the UI kit; shares a fake error to show the invalid input state.
    Route::get('/_ui', function () {
        View::share('errors', (new ViewErrorBag)->put('default', new MessageBag([
            'email' => __('ui.showcase.error_example'),
        ])));

        return view('dev.ui');
    })->name('dev.ui');
}

// Public routes that live outside the shop dashboard (e.g. staff invitations), one file per area.
foreach (glob(__DIR__.'/web/*.php') ?: [] as $file) {
    require $file;
}
