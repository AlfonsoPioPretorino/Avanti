<?php

declare(strict_types=1);

namespace App\Actions\Customer;

use App\Models\Customer;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Updates a guest customer's contact data. Customers linked to an account are read-only here: their
 * contact data belongs to the user (CustomerPolicy::update denies them; this is the safety net).
 */
final class UpdateCustomer
{
    /**
     * @param  array<string, mixed>  $input  keys: first_name, last_name, email, phone
     *
     * @throws ValidationException
     */
    public function handle(Customer $customer, array $input): Customer
    {
        if (! $customer->isGuest()) {
            throw new LogicException('The contact data of a customer with an account cannot be edited by the shop.');
        }

        $customer->fill(CustomerContactInput::validate($input))->save();

        return $customer;
    }
}
