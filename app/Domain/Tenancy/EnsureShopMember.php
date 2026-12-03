<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Models\Shop;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * `shop.member`: resolves the `{shop}` route parameter (slug) and makes it the CurrentShop, but only
 * for an authenticated user with an active membership in it.
 *
 * Status codes (see docs/02-ARCHITECTURE.md §3):
 * - 404 when the shop does not exist, is soft-deleted, or the user is not an active member of it.
 *   Non-members get exactly the same response as for a missing shop, so slugs of other tenants
 *   cannot be probed through `/gestione/...`.
 * - 403 (with an explanatory Italian message) only for people who are legitimately linked to the
 *   shop: members of a suspended shop. Also 403 for blocked accounts, checked before any lookup.
 */
final class EnsureShopMember
{
    public function __construct(private readonly CurrentShop $currentShop) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        abort_if($user->isBlocked(), 403, __('shop.errors.account_blocked'));

        $shop = $this->resolveShop($request->route('shop'));

        abort_if($shop === null, 404);

        // HOOK (Phase 2, impersonation): a Super Admin currently impersonating this shop will be let
        // through here (audit-logged) without a membership. Being a Super Admin alone grants nothing.
        $membership = $user->membershipFor($shop);

        abort_if($membership === null, 404);

        abort_if($shop->isSuspended(), 403, __('shop.errors.suspended'));

        $this->currentShop->set($shop, $membership);

        // Lets views call route('shop.xxx') without repeating the shop parameter.
        URL::defaults(['shop' => $shop->slug]);

        return $next($request);
    }

    private function resolveShop(mixed $parameter): ?Shop
    {
        if ($parameter instanceof Shop) {
            return $parameter->trashed() ? null : $parameter;
        }

        if (! is_string($parameter) || $parameter === '') {
            return null;
        }

        return Shop::query()->where('slug', $parameter)->first();
    }
}
