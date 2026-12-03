<?php

declare(strict_types=1);

namespace App\Actions\Customer;

use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Validation\ValidationException;

/**
 * Adds a guest customer (no Avanti account) to a shop: from the customers list or the manual
 * booking form. Authorisation (CustomerPolicy::create) is the caller's job.
 *
 * Usage: app(CreateGuestCustomer::class)->handle($shop, ['first_name' => 'Mario', 'phone' => '333 1234567']).
 * Validation errors use the input keys first_name, last_name, email, phone (see CustomerContactInput).
 */
final class CreateGuestCustomer
{
    /**
     * @param  array<string, mixed>  $input  keys: first_name, last_name, email, phone
     *
     * @throws ValidationException
     */
    public function handle(Shop $shop, array $input): Customer
    {
        $customer = new Customer(CustomerContactInput::validate($input));
        $customer->forceFill([
            'shop_id' => $shop->id,
            'user_id' => null,
        ])->save();

        return $customer;
    }
}
