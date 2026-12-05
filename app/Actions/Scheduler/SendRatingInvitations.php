<?php

declare(strict_types=1);

namespace App\Actions\Scheduler;

use App\Domain\Ratings\RatingRules;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use App\Notifications\Ratings\RatingInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * `avanti:rating-invitations` (daily, 10:00 Europe/Rome; docs/09-RATINGS.md §5). A completed visit gets a
 * "Com'è andata?" e-mail when:
 * - it started on the PREVIOUS local day (shop timezone) and `rating_invited_at` is null;
 * - the shop is public;
 * - the customer profile is linked to an account that is verified, not blocked/deleted and has
 *   `notify_rating_invitations` on;
 * - the user has neither rated this shop nor been invited for it in the last 60 days (a regular customer
 *   is not e-mailed every week).
 *
 * `rating_invited_at` records the invitations actually sent: each row is claimed with
 * `UPDATE … WHERE rating_invited_at IS NULL` before the mail is queued, so overlapping or repeated runs
 * never send twice. A visit that does not qualify is simply not picked again: only yesterday's visits are
 * ever looked at. (Marking skipped visits too would make every weekly visit restart the 60-day throttle.)
 */
final class SendRatingInvitations
{
    /** @return int invitations queued */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;
        /** @var array<int, Shop|null> $shops */
        $shops = [];

        // Yesterday in any shop timezone lies within the last 48 hours: the exact local day is checked below.
        Appointment::query()->withoutGlobalScopes()
            ->where('status', AppointmentStatus::Completed->value)
            ->whereNull('rating_invited_at')
            ->where('starts_at', '>=', $now->utc()->subHours(48))
            ->where('starts_at', '<', $now->utc())
            ->with(['customer' => fn ($query) => $query->withoutGlobalScopes()])
            ->chunkById(100, function (Collection $appointments) use ($now, &$sent, &$shops): void {
                foreach ($appointments as $appointment) {
                    /** @var Appointment $appointment */
                    try {
                        $shop = $shops[$appointment->shop_id] ??= Shop::query()->publiclyVisible()->find($appointment->shop_id);

                        if ($shop === null || ! $this->startedYesterday($appointment, $shop, $now)) {
                            continue;
                        }

                        $user = $this->recipient($appointment->customer);

                        if ($user === null || $this->throttled($user, $shop, $now) || ! $this->claim($appointment, $now)) {
                            continue;
                        }

                        $user->notify(new RatingInvitation($shop, $appointment));
                        $sent++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $sent;
    }

    private function startedYesterday(Appointment $appointment, Shop $shop, CarbonImmutable $now): bool
    {
        return $appointment->starts_at->setTimezone($shop->timezone)->toDateString()
            === $now->setTimezone($shop->timezone)->subDay()->toDateString();
    }

    private function recipient(?Customer $customer): ?User
    {
        if ($customer === null || $customer->user_id === null) {
            return null;
        }

        $user = User::query()->find($customer->user_id);

        return $user !== null
            && $user->hasVerifiedEmail()
            && ! $user->isBlocked()
            && $user->notify_rating_invitations
            ? $user : null;
    }

    /** Rated, or already invited, for this shop in the last RatingRules::INVITATION_THROTTLE_DAYS days. */
    private function throttled(User $user, Shop $shop, CarbonImmutable $now): bool
    {
        $since = $now->utc()->subDays(RatingRules::INVITATION_THROTTLE_DAYS);

        $rated = ShopRating::query()->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->where('user_id', $user->id)
            ->whereRaw('COALESCE(edited_at, created_at) >= ?', [$since])
            ->exists();

        return $rated || Appointment::query()->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->where('rating_invited_at', '>=', $since)
            ->whereIn('customer_id', Customer::query()->withoutGlobalScopes()->select('id')->where('shop_id', $shop->id)->where('user_id', $user->id))
            ->exists();
    }

    private function claim(Appointment $appointment, CarbonImmutable $now): bool
    {
        return Appointment::query()->withoutGlobalScopes()
            ->whereKey($appointment->getKey())
            ->whereNull('rating_invited_at')
            ->update(['rating_invited_at' => $now->utc()]) === 1;
    }
}
