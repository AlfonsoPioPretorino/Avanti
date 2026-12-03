<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Tenancy\Impersonation;
use App\Filament\Resources\Shops\ShopResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Termina" in the impersonation banner: ends the impersonation (audited) and goes back to the shop
 * in the admin panel. Harmless for anyone else (nothing to stop).
 */
final class StopImpersonationController
{
    public function __invoke(Request $request, Impersonation $impersonation): RedirectResponse
    {
        $shop = $impersonation->stop();
        $user = $request->user();

        if (! $user instanceof User || ! Impersonation::canImpersonate($user)) {
            return redirect()->route('home');
        }

        return redirect()->to($shop !== null
            ? ShopResource::getUrl('view', ['record' => $shop], panel: 'admin')
            : ShopResource::getUrl('index', panel: 'admin'));
    }
}
