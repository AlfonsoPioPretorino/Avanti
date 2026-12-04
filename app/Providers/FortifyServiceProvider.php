<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Domain\Account\AccountArea;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Fortify POST routes that Fortify itself does not throttle => our named limiter (config key).
     *
     * @var array<string, string>
     */
    private const array EXTRA_THROTTLED_ROUTES = [
        'register.store' => 'register',
        'password.email' => 'password-reset',
        'password.update' => 'password-reset',
    ];

    public function register(): void
    {
        // After login: the page the user was going to (e.g. a booking in progress) wins; otherwise the
        // side of the app they used last on this device, or their only shop (AccountArea).
        $this->app->singleton(LoginResponse::class, fn () => new class implements LoginResponse
        {
            public function toResponse($request): RedirectResponse
            {
                $user = $request->user();
                $fallback = $user instanceof User
                    ? AccountArea::landingUrl($user, is_string($area = $request->cookie(AccountArea::COOKIE)) ? $area : null)
                    : Fortify::redirects('login');

                return redirect()->intended($fallback);
            }
        });

        // After clicking the verification link: back to where the user was going, with a toast.
        $this->app->singleton(VerifyEmailResponse::class, fn () => new class implements VerifyEmailResponse
        {
            public function toResponse($request): RedirectResponse
            {
                return redirect()
                    ->intended(Fortify::redirects('email-verification'))
                    ->with('toast', ['type' => 'success', 'message' => __('auth.verify.verified')]);
            }
        });
    }

    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        $this->configureViews();
        $this->configureAuthentication();
        $this->configureRateLimiting();
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::registerView(fn () => view('auth.register'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', ['request' => $request]));
        Fortify::verifyEmailView(fn () => view('auth.verify-email'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));
    }

    /**
     * Blocked users (blocked_at set by a Super Admin) cannot log in; soft-deleted users are
     * excluded by the SoftDeletes global scope. The "blocked" message is only revealed after
     * a correct password, so it doesn't leak account state.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()
                ->where('email', Str::lower((string) $request->input(Fortify::username())))
                ->first();

            if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if ($user->isBlocked()) {
                throw ValidationException::withMessages([
                    Fortify::username() => [__('auth.blocked')],
                ]);
            }

            return $user;
        });
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by('register|'.$request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by('password-reset|'.$request->ip()));

        // Fortify only lets us configure limiters for login/2FA/passkeys: attach ours to the other
        // sensitive POST routes once all routes are registered. Cached routes already carry them.
        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }

            /** @var RoutingRoute $route */
            foreach (Route::getRoutes()->getRoutes() as $route) {
                $limiter = self::EXTRA_THROTTLED_ROUTES[$route->getName() ?? ''] ?? null;
                $limiterName = $limiter !== null ? config('fortify.limiters.'.$limiter) : null;

                if (is_string($limiterName) && ! in_array('throttle:'.$limiterName, $route->middleware(), true)) {
                    $route->middleware('throttle:'.$limiterName);
                }
            }
        });
    }
}
