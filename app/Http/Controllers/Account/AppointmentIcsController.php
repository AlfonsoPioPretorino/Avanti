<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Domain\CustomerBooking\AppointmentIcs;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** "Aggiungi al calendario": .ics of one of the user's appointments (404 for anyone else). */
final class AppointmentIcsController extends Controller
{
    public function __invoke(Appointment $appointment): Response
    {
        abort_unless(Gate::allows('viewAsCustomer', $appointment), 404);

        $shop = Shop::withTrashed()->findOrFail($appointment->shop_id);
        $staffName = ShopMember::query()->withoutGlobalScopes()->whereKey($appointment->shop_member_id)->value('display_name');

        $body = AppointmentIcs::render(
            $appointment,
            $shop,
            is_string($staffName) ? $staffName : null,
            route('account.appointments.show', $appointment),
        );

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.AppointmentIcs::filename($appointment, $shop).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
