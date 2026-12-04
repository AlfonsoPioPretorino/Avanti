<?php

declare(strict_types=1);

namespace App\Domain\Geo;

use App\Models\Shop;

/** A postal address (or just a city) to geocode. */
final readonly class Address
{
    /** Shop columns that make up the address: a change to any of them re-geocodes the shop. */
    public const array SHOP_FIELDS = ['address_line', 'postal_code', 'city', 'province', 'country'];

    public function __construct(
        public ?string $street = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $province = null,
        public string $country = 'IT',
    ) {}

    public static function fromShop(Shop $shop): self
    {
        return new self(
            street: self::clean($shop->getAttribute('address_line')),
            postalCode: self::clean($shop->getAttribute('postal_code')),
            city: self::clean($shop->getAttribute('city')),
            province: self::clean($shop->getAttribute('province')),
            country: self::clean($shop->getAttribute('country')) ?? 'IT',
        );
    }

    public static function city(string $city, string $country = 'IT'): self
    {
        return new self(city: self::clean($city), country: $country);
    }

    /** Nothing to locate without at least a city or a postal code. */
    public function isLocatable(): bool
    {
        return $this->city !== null || $this->postalCode !== null;
    }

    /** Identifies this exact address, so a queued job can tell whether the shop has moved since. */
    public function fingerprint(): string
    {
        return sha1(mb_strtolower(implode('|', [$this->street, $this->postalCode, $this->city, $this->province, $this->country])));
    }

    /** One line, e.g. "Via Roma 1, 20121 Milano MI, IT". */
    public function oneLine(): string
    {
        $town = trim(implode(' ', array_filter([$this->postalCode, $this->city, $this->province])));

        return implode(', ', array_filter([$this->street, $town, $this->country], fn (?string $part): bool => $part !== null && $part !== ''));
    }

    private static function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
