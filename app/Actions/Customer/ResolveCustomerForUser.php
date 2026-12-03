<?php

declare(strict_types=1);

namespace App\Actions\Customer;

use App\Domain\Tenancy\CurrentShop;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The per-shop customer profile of a registered user, created on first booking (docs/03-DATA-MODEL.md,
 * customers). Name, email and phone are copied from the account at creation; a profile the shop had
 * soft-deleted is restored. Safe under concurrent first bookings (unique shop_id + user_id).
 */
final class ResolveCustomerForUser
{
    public function handle(Shop $shop, User $user): Customer
    {
        return app(CurrentShop::class)->runAs($shop, function () use ($shop, $user): Customer {
            $existing = $this->find($shop, $user);

            if ($existing !== null) {
                if ($existing->trashed()) {
                    $existing->restore();
                }

                return $existing;
            }

            $customer = new Customer([
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'phone' => $user->phone,
            ]);
            $customer->shop_id = $shop->id;
            $customer->user_id = $user->id;

            try {
                $customer->save();
            } catch (UniqueConstraintViolationException) {
                // A concurrent request created it first.
                return $this->find($shop, $user) ?? throw new \RuntimeException('Customer profile vanished.');
            }

            return $customer;
        });
    }

    private function find(Shop $shop, User $user): ?Customer
    {
        return Customer::query()->withoutGlobalScopes()->withTrashed()
            ->where('shop_id', $shop->id)->where('user_id', $user->id)->first();
    }
}
