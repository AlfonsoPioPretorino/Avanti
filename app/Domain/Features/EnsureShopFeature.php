<?php

declare(strict_types=1);

namespace App\Domain\Features;

use App\Domain\Tenancy\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `shop.feature:{feature}`: 404 when the current shop's plan does not include the feature, the same
 * response as a page that does not exist (the module is simply not there for that shop). Runs after
 * `shop.member`, which sets the CurrentShop; also re-applied on Livewire updates (persistent middleware).
 */
final class EnsureShopFeature
{
    public function __construct(private readonly CurrentShop $currentShop) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $shop = $this->currentShop->get();

        abort_if($shop === null || Features::for($shop)->disabled($feature), 404);

        return $next($request);
    }
}
