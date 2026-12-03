<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Enums\ShopRole;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use LogicException;

/**
 * The "virtual owner" membership of a Super Admin impersonating a shop (see {@see Impersonation}).
 *
 * Never persisted: it only exists in memory so that the `shop.member` middleware and the policies
 * (through ResolvesShopMembership) can treat the admin as an owner of exactly that shop. Saving or
 * deleting it throws. `id` is null; code that needs a real staff row must not rely on it.
 */
final class ImpersonatedOwnerMembership extends ShopMember
{
    protected $table = 'shop_members';

    public static function for(User $admin, Shop|int $shop): self
    {
        $member = new self;
        $member->forceFill([
            'shop_id' => $shop instanceof Shop ? $shop->getKey() : $shop,
            'user_id' => $admin->getKey(),
            'display_name' => mb_substr($admin->full_name, 0, 100),
            'role' => ShopRole::Owner,
            'permissions' => [],
            'is_bookable' => false,
            'is_active' => true,
            'sort_order' => 0,
        ]);
        $member->setRelation('user', $admin);

        if ($shop instanceof Shop) {
            $member->setRelation('shop', $shop);
        }

        return $member;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        throw new LogicException('The impersonation membership is virtual and cannot be saved.');
    }

    public function delete(): ?bool
    {
        throw new LogicException('The impersonation membership is virtual and cannot be deleted.');
    }

    public function getMorphClass(): string
    {
        return (new ShopMember)->getMorphClass();
    }

    public function getForeignKey(): string
    {
        return 'shop_member_id';
    }
}
