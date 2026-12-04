<?php

declare(strict_types=1);

namespace App\Domain\Account;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;

/**
 * The two sides a user with a shop moves between: the customer area (search, book, "I miei
 * appuntamenti") and the management of each of their shops (/gestione/{shop}).
 *
 * The last side used is remembered on the device (cookie `avanti_area`: a shop slug, or "cliente"
 * after "Area clienti" in the account menu) and decides where the user lands after logging in, so an
 * owner goes straight to work and a customer straight to booking. The cookie only holds that choice;
 * it is checked against the user's current memberships, so it never grants access to anything.
 */
final class AccountArea
{
    public const string COOKIE = 'avanti_area';

    public const string CUSTOMER = 'cliente';

    private const int REMEMBER_MINUTES = 60 * 24 * 365;

    private function __construct() {}

    /**
     * Shops the user manages (active membership, shop not deleted), by name.
     *
     * @return Collection<int, Shop>
     */
    public static function shopsFor(User $user): Collection
    {
        return $user->shops()->orderBy('name')->get(['shops.id', 'shops.name', 'shops.slug']);
    }

    /**
     * Where to go after login when no page was requested:
     * 1. the shop remembered on this device, if the user still manages it;
     * 2. the customer area, if that was the last side used;
     * 3. the only shop the user manages;
     * 4. otherwise the home page (customers, and owners of several shops: the menu lists them).
     */
    public static function landingUrl(User $user, ?string $remembered): string
    {
        if ($remembered === self::CUSTOMER) {
            return route('home');
        }

        $shops = self::shopsFor($user);

        if ($remembered !== null && ($shop = $shops->firstWhere('slug', $remembered)) !== null) {
            return route('shop.dashboard', ['shop' => $shop->slug]);
        }

        return $shops->count() === 1
            ? route('shop.dashboard', ['shop' => $shops->first()->slug])
            : route('home');
    }

    public static function remember(string $area): void
    {
        Cookie::queue(Cookie::make(self::COOKIE, $area, self::REMEMBER_MINUTES, sameSite: 'lax'));
    }
}
