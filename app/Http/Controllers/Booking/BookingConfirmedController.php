<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Result page after an online booking (docs/01-PRODUCT-SPEC.md §4.4 step 5): confirmed or waiting for
 * the shop, .ics download, link to "my appointments". Refresh-safe; 404 for anyone but the customer.
 */
final class BookingConfirmedController extends Controller
{
    public function __invoke(Shop $shop, Appointment $appointment): View
    {
        abort_unless($appointment->shop_id === $shop->id && Gate::allows('viewAsCustomer', $appointment), 404);

        $appointment->loadMissing('member');

        return view('booking.confirmed', [
            'shop' => $shop,
            'appointment' => $appointment,
        ]);
    }
}
