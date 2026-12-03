<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Shop;
use App\Support\IcsCalendar;
use App\Support\Phone;
use Carbon\CarbonImmutable;

/**
 * "Aggiungi al calendario" file for a customer's appointment (docs/01-PRODUCT-SPEC.md §4.4–4.5).
 * Times in UTC; UID "{ulid}@avanti" so re-downloading after a change updates the same event.
 */
final class AppointmentIcs
{
    public static function render(Appointment $appointment, Shop $shop, ?string $staffName = null, ?string $url = null): string
    {
        $description = array_filter([
            $staffName !== null ? __('appointments.ics.staff', ['name' => $staffName]) : null,
            $shop->phone ? __('appointments.ics.phone', ['phone' => Phone::formatInternational($shop->phone) ?? $shop->phone]) : null,
            $url !== null ? __('appointments.ics.manage', ['url' => $url]) : null,
        ]);

        return (new IcsCalendar)->addEvent(
            uid: $appointment->ulid.'@avanti',
            start: $appointment->starts_at,
            end: $appointment->ends_at,
            summary: __('appointments.ics.summary', ['service' => $appointment->service_name, 'shop' => $shop->name]),
            location: self::address($shop),
            description: implode("\n", $description),
            status: self::status($appointment->status),
            stamp: CarbonImmutable::now(),
            url: $url,
        )->render();
    }

    public static function filename(Appointment $appointment, Shop $shop): string
    {
        return 'appuntamento-'.$appointment->starts_at->setTimezone($shop->timezone)->format('Y-m-d').'.ics';
    }

    /** "Barberia Rossi, Via Roma 1, 00100 Roma (RM)" */
    public static function address(Shop $shop): string
    {
        return implode(', ', array_filter([$shop->name, self::streetAddress($shop)]));
    }

    /** "Via Roma 1, 00100 Roma (RM)", or null when the shop has no address. */
    public static function streetAddress(Shop $shop): ?string
    {
        $cityLine = trim(implode(' ', array_filter([
            $shop->getAttribute('postal_code'),
            $shop->getAttribute('city'),
            $shop->getAttribute('province') ? '('.$shop->getAttribute('province').')' : null,
        ])));

        $address = implode(', ', array_filter([$shop->getAttribute('address_line'), $cityLine !== '' ? $cityLine : null]));

        return $address !== '' ? $address : null;
    }

    private static function status(AppointmentStatus $status): string
    {
        return match (true) {
            $status === AppointmentStatus::Pending => 'TENTATIVE',
            $status->isCancelled() => 'CANCELLED',
            default => 'CONFIRMED',
        };
    }
}
