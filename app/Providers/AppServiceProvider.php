<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Feedback\ServerTrail;
use App\Domain\Feedback\TrailRedactor;
use App\Domain\Geo\Geocoder;
use App\Domain\Geo\NominatimGeocoder;
use App\Domain\Geo\NullGeocoder;
use App\Domain\Geo\RequestThrottle;
use App\Models\User;
use App\Support\EmailVerification;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Component;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Maps: swap the provider here (config/geo.php).
        $this->app->bind(Geocoder::class, fn ($app): Geocoder => match (config('geo.geocoder')) {
            'nominatim' => NominatimGeocoder::fromConfig($app->make(RequestThrottle::class)),
            default => new NullGeocoder,
        });

        // Pilot feedback (docs/10-PILOT-FEEDBACK.md §6): the Livewire call collector lives for one request.
        $this->app->scoped(ServerTrail::class);
        $this->app->singleton(TrailRedactor::class, fn ($app): TrailRedactor => TrailRedactor::fromRoutes($app['router']->getRoutes()));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Feedback trail: Livewire methods called in this request, as `component.method` (never the parameters).
        // Always registered, a no-op while the feature is off (checked per call, so it can be toggled at runtime).
        Livewire::listen('call', function (mixed $component, mixed $method): void {
            if ($component instanceof Component && is_string($method) && ServerTrail::enabled()) {
                $this->app->make(ServerTrail::class)->recordCall($component->getName(), $method);
            }
        });

        // AVANTI_SKIP_EMAIL_VERIFICATION: an account still waiting for the link is verified when it logs in.
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                EmailVerification::skipFor($event->user);
            }
        });
    }
}
