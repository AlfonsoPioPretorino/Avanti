<?php

declare(strict_types=1);

namespace App\Actions\Customer;

use App\Models\Customer;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the shop's private notes on a customer (never shown to the customer). Blank = no notes.
 * Authorisation (CustomerPolicy::updateNotes, `manage_customers`) is the caller's job.
 */
final class UpdateCustomerNotes
{
    public const int MAX_LENGTH = 2000;

    /**
     * @throws ValidationException
     */
    public function handle(Customer $customer, ?string $notes): Customer
    {
        $notes = $notes === null ? null : trim($notes);
        $notes = $notes === '' ? null : $notes;

        Validator::make(['notes' => $notes], [
            'notes' => ['nullable', 'string', 'max:'.self::MAX_LENGTH],
        ], [], [
            'notes' => __('customers.fields.notes'),
        ])->validate();

        $customer->forceFill(['notes' => $notes])->save();

        return $customer;
    }
}
