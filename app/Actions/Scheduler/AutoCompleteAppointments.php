<?php

declare(strict_types=1);

namespace App\Actions\Scheduler;

use App\Actions\Booking\ChangeAppointmentStatus;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * `avanti:auto-complete` (hourly): confirmed appointments whose `ends_at + auto_complete_after_hours`
 * has passed become `completed` through ChangeAppointmentStatus (history row, actor null, reason
 * "Completato automaticamente"). Per shop setting; null = off. Pending appointments are left alone:
 * the shop never accepted them, so they stay visible as unanswered requests. Soft-deleted shops are
 * skipped; suspended ones are included (bookkeeping only). One failing row never stops the run.
 */
final class AutoCompleteAppointments
{
    public function __construct(private readonly ChangeAppointmentStatus $changeStatus) {}

    /** @return int Number of appointments completed. */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $completed = 0;

        foreach (Shop::query()->lazyById(100) as $shop) {
            $hours = $shop->booking_settings->autoCompleteAfterHours;

            if ($hours === null || $hours < 0) {
                continue;
            }

            Appointment::query()
                ->withoutGlobalScopes()
                ->where('shop_id', $shop->id)
                ->where('status', AppointmentStatus::Confirmed->value)
                ->where('ends_at', '<=', $now->utc()->subHours($hours))
                ->chunkById(100, function (Collection $appointments) use (&$completed): void {
                    foreach ($appointments as $appointment) {
                        /** @var Appointment $appointment */
                        try {
                            $this->changeStatus->handle($appointment, AppointmentStatus::Completed, null, __('notifications.auto_complete.reason'));
                            $completed++;
                        } catch (Throwable $e) {
                            report($e);
                        }
                    }
                });
        }

        return $completed;
    }
}
