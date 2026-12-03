<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Audit\AuditLogger;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Session\Session;

/**
 * Super Admin impersonation of a shop (support), stored in the session.
 *
 * - Only a Super Admin who is not blocked can start it; the shop must not be soft-deleted (suspended
 *   shops are allowed: that is when support needs it most).
 * - While active, the admin gets a non-persisted owner membership ({@see ImpersonatedOwnerMembership})
 *   for that shop only, in the `shop.member` middleware and in every policy. Being a Super Admin alone
 *   still grants nothing on `/gestione`.
 * - It ends on stop, on logout (the session is invalidated), after {@see self::TTL_MINUTES} minutes from
 *   the start (absolute, not sliding), or as soon as the admin is demoted/blocked or a different user is
 *   authenticated on the session (checked on every read).
 * - Start/stop are audited (`shop.impersonation_started` / `shop.impersonation_stopped`).
 */
final class Impersonation
{
    public const int TTL_MINUTES = 60;

    private const string SESSION_KEY = 'impersonation';

    public function __construct(
        private readonly Application $app,
        private readonly AuthFactory $auth,
        private readonly AuditLogger $audit,
    ) {}

    public static function canImpersonate(User $user): bool
    {
        return $user->is_super_admin && ! $user->isBlocked();
    }

    /**
     * @throws AuthorizationException when the user may not impersonate or the shop is deleted
     */
    public function start(User $admin, Shop $shop): void
    {
        if (! self::canImpersonate($admin) || $this->auth->guard()->id() !== $admin->getKey()) {
            throw new AuthorizationException(__('admin.shops.impersonation.not_allowed'));
        }

        if ($shop->trashed()) {
            throw new AuthorizationException(__('admin.shops.impersonation.shop_deleted'));
        }

        if ($this->raw() !== null) {
            $this->stop('replaced');
        }

        $startedAt = now();

        $this->session()->put(self::SESSION_KEY, [
            'admin_id' => $admin->getKey(),
            'shop_id' => $shop->getKey(),
            'started_at' => $startedAt->getTimestamp(),
        ]);

        $this->audit->log('shop.impersonation_started', $shop, [
            'expires_at' => $startedAt->copy()->addMinutes(self::TTL_MINUTES)->toIso8601String(),
        ], $shop->id);
    }

    /**
     * Ends the impersonation (if any) and returns the shop that was impersonated.
     *
     * @param  string  $reason  manual | expired | revoked | replaced
     */
    public function stop(string $reason = 'manual'): ?Shop
    {
        $data = $this->raw();

        if ($data === null) {
            return null;
        }

        $this->session()->forget(self::SESSION_KEY);

        $shop = Shop::withTrashed()->find($data['shop_id']);

        $this->audit->log('shop.impersonation_stopped', $shop, [
            'reason' => $reason,
            'duration_seconds' => max(0, now()->getTimestamp() - $data['started_at']),
        ], $data['shop_id']);

        return $shop;
    }

    /**
     * Id of the shop being impersonated by the authenticated user, or null. Ends an expired or no
     * longer legitimate impersonation as a side effect.
     */
    public function shopId(): ?int
    {
        $data = $this->raw();

        if ($data === null) {
            return null;
        }

        $user = $this->auth->guard()->user();

        if (! $user instanceof User || $user->getKey() !== $data['admin_id'] || ! self::canImpersonate($user)) {
            $this->stop('revoked');

            return null;
        }

        if (now()->getTimestamp() >= $data['started_at'] + self::TTL_MINUTES * 60) {
            $this->stop('expired');

            return null;
        }

        return $data['shop_id'];
    }

    public function isActive(): bool
    {
        return $this->shopId() !== null;
    }

    public function isImpersonating(Shop|int $shop): bool
    {
        $shopId = $shop instanceof Shop ? $shop->getKey() : $shop;

        return $shopId !== null && $this->shopId() === (int) $shopId;
    }

    /**
     * The virtual owner membership of the given user in the given shop, only when that user is the
     * authenticated admin impersonating exactly that shop.
     */
    public function membershipFor(User $user, Shop|int $shop): ?ShopMember
    {
        if ($user->getKey() !== $this->auth->guard()->id() || ! $this->isImpersonating($shop)) {
            return null;
        }

        return ImpersonatedOwnerMembership::for($user, $shop);
    }

    /**
     * @return array{admin_id: int, shop_id: int, started_at: int}|null
     */
    private function raw(): ?array
    {
        if (! $this->app->bound('session.store')) {
            return null;
        }

        $data = $this->session()->get(self::SESSION_KEY);

        if (! is_array($data) || ! is_int($data['admin_id'] ?? null) || ! is_int($data['shop_id'] ?? null) || ! is_int($data['started_at'] ?? null)) {
            return null;
        }

        return ['admin_id' => $data['admin_id'], 'shop_id' => $data['shop_id'], 'started_at' => $data['started_at']];
    }

    private function session(): Session
    {
        /** @var Session */
        return $this->app->make('session.store');
    }
}
