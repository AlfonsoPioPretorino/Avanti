<?php

declare(strict_types=1);

namespace App\Actions\Scheduler;

use App\Domain\Notifications\NotificationRecipients;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Notifications\Appointments\AppointmentReminder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * 24 h reminders (`avanti:send-reminders`, every 15 minutes). An appointment gets one when:
 * - it is confirmed, its reminder_sent_at is null and it starts in (now, now + 24 h];
 * - it was booked (created_at) at least 24 h before its start: later bookings just received their
 *   confirmation e-mail, a reminder minutes later would be noise. The same holds for a pending request
 *   confirmed, or an appointment moved to a new start, inside the 24 h window: those actions set
 *   reminder_sent_at through noLongerDue() (meaning "no reminder due"), a move made earlier clears it;
 * - the customer is reachable: an account that is not deleted/blocked and has `notify_reminders` on,
 *   or a guest profile with an e-mail (guests have no preferences: the reminder is part of the
 *   appointment the shop booked for them);
 * - the shop is not deleted.
 *
 * Idempotent: each row is claimed with `UPDATE … WHERE reminder_sent_at IS NULL` before the mail is
 * queued, so overlapping or repeated runs never send twice (at most once: a mail that fails in the
 * queue is not re-sent by the next run).
 */
final class SendAppointmentReminders
{
    public const int HOURS_BEFORE = 24;

    /** @return int Number of reminders queued. */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;

        $this->due($now)->chunkById(100, function (Collection $appointments) use ($now, &$sent): void {
            foreach ($appointments as $appointment) {
                /** @var Appointment $appointment */
                try {
                    if ($this->claim($appointment, $now)) {
                        $recipient = NotificationRecipients::customer($appointment);
                        $recipient?->notify(new AppointmentReminder($appointment));
                        $sent += $recipient !== null ? 1 : 0;
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });

        return $sent;
    }

    /**
     * @return Builder<Appointment>
     */
    public function due(CarbonImmutable $now): Builder
    {
        $now = $now->utc();

        return Appointment::query()
            ->withoutGlobalScopes()
            ->where('status', AppointmentStatus::Confirmed->value)
            ->whereNull('reminder_sent_at')
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->addHours(self::HOURS_BEFORE))
            ->whereRaw('appointments.created_at <= DATE_SUB(appointments.starts_at, INTERVAL '.self::HOURS_BEFORE.' HOUR)')
            ->whereExists(fn (QueryBuilder $shops) => $shops->from('shops')
                ->whereColumn('shops.id', 'appointments.shop_id')
                ->whereNull('shops.deleted_at'))
            ->whereExists(fn (QueryBuilder $customers) => $customers->from('customers')
                ->whereColumn('customers.id', 'appointments.customer_id')
                ->whereNull('customers.deleted_at')
                ->where(fn (QueryBuilder $reachable) => $reachable
                    ->where(fn (QueryBuilder $guest) => $guest->whereNull('customers.user_id')->whereNotNull('customers.email')->where('customers.email', '!=', ''))
                    ->orWhereExists(fn (QueryBuilder $users) => $users->from('users')
                        ->whereColumn('users.id', 'customers.user_id')
                        ->where('users.notify_reminders', true)
                        ->whereNull('users.deleted_at')
                        ->whereNull('users.blocked_at'))));
    }

    /**
     * reminder_sent_at for an appointment whose details the customer has just been given (confirmed,
     * or moved to $startsAt): inside the 24 h window no reminder follows, before it a fresh one is due.
     */
    public static function noLongerDue(CarbonImmutable $startsAt, CarbonImmutable $now): ?CarbonImmutable
    {
        return $now->utc()->addHours(self::HOURS_BEFORE)->greaterThan($startsAt) ? $now->utc() : null;
    }

    /** Atomically marks the reminder as sent; false when another run (or a status change) got there first. */
    private function claim(Appointment $appointment, CarbonImmutable $now): bool
    {
        $claimed = Appointment::query()
            ->withoutGlobalScopes()
            ->whereKey($appointment->getKey())
            ->whereNull('reminder_sent_at')
            ->where('status', AppointmentStatus::Confirmed->value)
            ->update(['reminder_sent_at' => $now->utc()]) === 1;

        if ($claimed) {
            $appointment->setAttribute('reminder_sent_at', $now->utc());
        }

        return $claimed;
    }
}
