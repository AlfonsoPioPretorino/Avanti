<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Features\EnsureShopFeature;
use App\Domain\Tenancy\CurrentShop;
use App\Domain\Tenancy\EnsureShopMember;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: one instance per request / queue job, flushed automatically between them.
        $this->app->scoped(CurrentShop::class);
    }

    public function boot(): void
    {
        // Livewire update requests (/livewire/update) re-run this middleware with the original
        // route parameters, so CurrentShop is set (and membership re-checked) on every action.
        // The feature switch is re-checked the same way (after the membership, which sets the shop).
        Livewire::addPersistentMiddleware([EnsureShopMember::class, EnsureShopFeature::class]);
    }
}
