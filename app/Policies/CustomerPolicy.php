<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffPermission;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use App\Policies\Concerns\ResolvesShopMembership;

/**
 * Shop-side CRM-lite (docs/01-PRODUCT-SPEC.md §4.7). Every active member may see the shop's customers
 * and add/edit guests' contact data; private notes need `manage_customers` (owners implicitly).
 * Customers linked to an account (user_id set) have read-only contact data: it belongs to the user.
 * Always uses the customer's own shop_id. No Super Admin bypass (only impersonation, via the trait).
 */
class CustomerPolicy
{
    use ResolvesShopMembership;

    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->membership($user, $customer->shop_id) !== null;
    }

    /** Add a guest customer (no account), e.g. from the customers list or the manual booking form. */
    public function create(User $user, Shop $shop): bool
    {
        return $this->membership($user, $shop) !== null;
    }

    /** Edit contact data: guests only. */
    public function update(User $user, Customer $customer): bool
    {
        return $customer->isGuest() && $this->membership($user, $customer->shop_id) !== null;
    }

    public function updateNotes(User $user, Customer $customer): bool
    {
        return $this->membership($user, $customer->shop_id)?->hasPermission(StaffPermission::ManageCustomers) ?? false;
    }
}
