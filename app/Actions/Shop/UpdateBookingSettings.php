<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Models\Shop;

/**
 * Booking rules of a shop (App\Domain\Shop\BookingSettings). Keys not given keep their current value.
 */
final class UpdateBookingSettings
{
    public const array SLOT_INTERVALS = [5, 10, 15, 30];

    /**
     * @param  array<string, mixed>  $data  snake_case BookingSettings keys
     */
    public function handle(Shop $shop, array $data): Shop
    {
        $shop->booking_settings = $shop->booking_settings->with($data);
        $shop->save();

        return $shop;
    }
}
