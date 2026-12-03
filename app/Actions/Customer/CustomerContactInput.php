<?php

declare(strict_types=1);

namespace App\Actions\Customer;

use App\Support\Phone;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Validates and normalises a guest customer's contact data (shared by CreateGuestCustomer and
 * UpdateCustomer). Input keys (also the error keys): first_name, last_name, email, phone.
 *
 * Rules: first name required (≤ 80), last name optional (≤ 80), at least one of phone/email.
 * Phone is read as Italian unless it has an international prefix and stored as E.164; e-mail is
 * lower-cased. Blank optional values become null.
 */
final class CustomerContactInput
{
    public const int MAX_NAME = 80;

    /**
     * @param  array<string, mixed>  $input
     * @return array{first_name: string, last_name: string|null, email: string|null, phone: string|null}
     *
     * @throws ValidationException
     */
    public static function validate(array $input): array
    {
        $data = [
            'first_name' => self::clean($input['first_name'] ?? null),
            'last_name' => self::clean($input['last_name'] ?? null),
            'email' => self::clean($input['email'] ?? null),
            'phone' => self::clean($input['phone'] ?? null),
        ];

        $validator = Validator::make($data, [
            'first_name' => ['required', 'string', 'max:'.self::MAX_NAME],
            'last_name' => ['nullable', 'string', 'max:'.self::MAX_NAME],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [], [
            'first_name' => __('customers.fields.first_name'),
            'last_name' => __('customers.fields.last_name'),
            'email' => __('customers.fields.email'),
            'phone' => __('customers.fields.phone'),
        ]);

        $validator->after(function ($validator) use ($data): void {
            if ($data['phone'] === null && $data['email'] === null) {
                $validator->errors()->add('phone', __('customers.validation.contact_required'));
            } elseif ($data['phone'] !== null && ! $validator->errors()->has('phone') && Phone::toE164($data['phone']) === null) {
                $validator->errors()->add('phone', __('customers.validation.phone_invalid'));
            }
        });

        $validator->validate();

        return [
            'first_name' => (string) $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'] === null ? null : mb_strtolower($data['email']),
            'phone' => Phone::toE164($data['phone']),
        ];
    }

    private static function clean(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
