<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;

/**
 * Appointments of a shop as FullCalendar events for one visible range, filtered with
 * Appointment::visibleTo() (same rule as AppointmentPolicy::view). Times are shop-local wall-clock
 * strings (see WallClock). One query with eager loads, no N+1.
 *
 * Appointments during an absence or a closure (UnavailableAppointments) get `avanti-event-unavailable`.
 *
 * `editable` mirrors AppointmentPolicy::update so the calendar only offers drag & drop where it can
 * succeed; the server authorises every move again.
 */
final class CalendarFeed
{
    /**
     * @param  int|null  $memberId  one member only (already checked to belong to $shop), null = everyone visible
     * @return list<array<string, mixed>>
     */
    public function events(
        Shop $shop,
        ShopMember $viewer,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc,
        ?int $memberId = null,
        bool $includeCancelled = false,
    ): array {
        $timezone = $shop->timezone;
        $canManageAll = $viewer->is_active && $viewer->hasPermission(StaffPermission::ManageAllAppointments);

        $appointments = Appointment::query()
            ->visibleTo($viewer)
            ->where('appointments.shop_id', $shop->id)
            ->where('starts_at', '<', $toUtc->utc())
            ->where('ends_at', '>', $fromUtc->utc())
            ->when($memberId !== null, fn ($query) => $query->where('shop_member_id', $memberId))
            ->when(! $includeCancelled, fn ($query) => $query->whereNotIn('status', [
                AppointmentStatus::CancelledByCustomer->value,
                AppointmentStatus::CancelledByShop->value,
            ]))
            ->with([
                'customer:id,shop_id,first_name,last_name',
                'member:id,shop_id,display_name,calendar_color',
            ])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        // Appointments during an absence or a closure added after them (UnavailableAppointments): highlighted.
        $unavailable = $appointments->isEmpty() ? [] : array_flip(UnavailableAppointments::query($shop, $viewer)
            ->where('appointments.starts_at', '<', $toUtc->utc())
            ->where('appointments.ends_at', '>', $fromUtc->utc())
            ->pluck('appointments.ulid')
            ->all());

        return $appointments->map(function (Appointment $appointment) use ($timezone, $viewer, $canManageAll, $unavailable): array {
            $status = $appointment->status;
            $editable = $status->isActive() && $viewer->is_active
                && ($canManageAll || ($viewer->exists && (int) $viewer->getKey() === $appointment->shop_member_id));
            $color = $appointment->member->calendar_color ?? '#78716C';

            return [
                'id' => $appointment->ulid,
                'title' => $appointment->customer->full_name ?? '',
                'start' => WallClock::format($appointment->starts_at, $timezone),
                'end' => WallClock::format($appointment->ends_at, $timezone),
                'editable' => $editable,
                'classNames' => isset($unavailable[$appointment->ulid])
                    ? ['avanti-event', 'avanti-status-'.self::statusClass($status), 'avanti-event-unavailable']
                    : ['avanti-event', 'avanti-status-'.self::statusClass($status)],
                'extendedProps' => [
                    'unavailable' => isset($unavailable[$appointment->ulid]),
                    'service' => $appointment->service_name,
                    'member' => $appointment->member->display_name ?? '',
                    'memberId' => $appointment->shop_member_id,
                    'color' => $color,
                    'status' => $status->value,
                    'statusLabel' => $status->label(),
                ],
            ];
        })->values()->all();
    }

    /** CSS modifier: both cancellation statuses look the same. */
    public static function statusClass(AppointmentStatus $status): string
    {
        return $status->isCancelled() ? 'cancelled' : $status->value;
    }
}
