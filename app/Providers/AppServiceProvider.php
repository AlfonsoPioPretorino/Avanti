<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Geo\Geocoder;
use App\Domain\Geo\NominatimGeocoder;
use App\Domain\Geo\NullGeocoder;
use App\Domain\Geo\RequestThrottle;
use Illuminate\Support\ServiceProvider;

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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
