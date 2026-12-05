<?php

use App\Domain\Features\EnsureShopFeature;
use App\Domain\Tenancy\EnsureShopMember;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\LogoutBlockedUser;
use App\Http\Middleware\RecordFeedbackTrail;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Shop dashboard (tenant area). Every route here is covered by TenantIsolationTest.
            Route::middleware(['web', 'auth', 'verified', 'shop.member'])
                ->prefix('gestione/{shop:slug}')
                ->name('shop.')
                ->group(base_path('routes/shop.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A user blocked by a Super Admin loses an existing session (incl. "remember me") on the next request.
        $middleware->appendToGroup('web', LogoutBlockedUser::class);

        // Pilot feedback (docs/10-PILOT-FEEDBACK.md §6.1): request ID on every request (always on, X-Request-Id +
        // log context); the session trail of the last requests (no-op while AVANTI_FEEDBACK_ENABLED is off).
        $middleware->prepend(AssignRequestId::class);
        $middleware->appendToGroup('web', RecordFeedbackTrail::class);

        $middleware->alias([
            'shop.member' => EnsureShopMember::class,
            // Per-shop feature switch (Features), e.g. `shop.feature:inventory`: 404 when the plan lacks it.
            'shop.feature' => EnsureShopFeature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
