<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Models\Shop;
use App\Models\ShopMember;

/**
 * The tenant of the current request (registered as a scoped singleton, so it is reset between
 * requests and queue jobs). Set by the `shop.member` middleware after the membership check;
 * read by the BelongsToShop global scope.
 */
final class CurrentShop
{
    private ?Shop $shop = null;

    private ?ShopMember $member = null;

    /**
     * @param  ShopMember|null  $member  the authenticated user's membership in this shop, if any
     */
    public function set(Shop $shop, ?ShopMember $member = null): void
    {
        $this->shop = $shop;
        $this->member = $member;
    }

    public function get(): ?Shop
    {
        return $this->shop;
    }

    public function member(): ?ShopMember
    {
        return $this->member;
    }

    /**
     * True when the current member is a Super Admin's virtual owner membership (impersonation).
     */
    public function isImpersonated(): bool
    {
        return $this->member instanceof ImpersonatedOwnerMembership;
    }

    public function id(): ?int
    {
        return $this->shop?->id;
    }

    public function has(): bool
    {
        return $this->shop !== null;
    }

    public function clear(): void
    {
        $this->shop = null;
        $this->member = null;
    }

    /**
     * Runs the callback with the given shop as current, restoring the previous one afterwards
     * (handy for jobs, commands and tests).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(Shop $shop, callable $callback): mixed
    {
        [$previousShop, $previousMember] = [$this->shop, $this->member];
        [$this->shop, $this->member] = [$shop, null];

        try {
            return $callback();
        } finally {
            [$this->shop, $this->member] = [$previousShop, $previousMember];
        }
    }
}
