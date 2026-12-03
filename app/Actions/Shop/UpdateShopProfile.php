<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Models\Shop;
use App\Support\Phone;

/**
 * Public profile of a shop: name, category, description, address and contacts.
 * Input is already validated (see App\Livewire\Shop\Settings\Profile); this normalises and saves.
 * The slug is deliberately not editable: it is printed on QR posters.
 */
final class UpdateShopProfile
{
    /**
     * @param  array{name: string, category_id: int|string, description?: string|null, address_line?: string|null,
     *     postal_code?: string|null, city?: string|null, province?: string|null, phone?: string|null,
     *     email?: string|null, website?: string|null}  $data
     */
    public function handle(Shop $shop, array $data): Shop
    {
        $shop->fill([
            'name' => trim($data['name']),
            'category_id' => (int) $data['category_id'],
            'description' => self::nullable($data['description'] ?? null),
            'address_line' => self::nullable($data['address_line'] ?? null),
            'postal_code' => self::nullable($data['postal_code'] ?? null),
            'city' => self::nullable($data['city'] ?? null),
            'province' => ($province = self::nullable($data['province'] ?? null)) === null ? null : strtoupper($province),
            'phone' => Phone::toE164(self::nullable($data['phone'] ?? null)),
            'email' => ($email = self::nullable($data['email'] ?? null)) === null ? null : strtolower($email),
            'website' => self::normaliseWebsite($data['website'] ?? null),
        ])->save();

        return $shop;
    }

    /** "www.example.it" → "https://www.example.it"; blank → null. */
    public static function normaliseWebsite(?string $website): ?string
    {
        $website = self::nullable($website);

        if ($website === null) {
            return null;
        }

        return preg_match('#^https?://#i', $website) === 1 ? $website : 'https://'.$website;
    }

    private static function nullable(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
