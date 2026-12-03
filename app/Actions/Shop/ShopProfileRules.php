<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use Illuminate\Support\Arr;

/**
 * Validation rules for the shop profile, shared by the settings page and the onboarding wizard
 * (which requires the address, because a shop can't be published without one).
 */
final class ShopProfileRules
{
    public const BASICS = ['name', 'category_id', 'description'];

    public const ADDRESS = ['address_line', 'postal_code', 'city', 'province', 'phone', 'email', 'website'];

    /**
     * @param  list<string>|null  $only  limit to these fields
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $requireAddress = false, ?array $only = null): array
    {
        $address = $requireAddress ? 'required' : 'nullable';

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'address_line' => [$address, 'string', 'max:255'],
            'postal_code' => [$address, 'regex:/^\d{5}$/'],
            'city' => [$address, 'string', 'max:120'],
            'province' => [$address, 'regex:/^[A-Z]{2}$/'],
            'phone' => ['nullable', 'string', 'max:30', 'phone:INTERNATIONAL,IT'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
        ];

        return $only === null ? $rules : Arr::only($rules, $only);
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'postal_code.regex' => __('settings.validation.postal_code'),
            'province.regex' => __('settings.validation.province'),
        ];
    }
}
