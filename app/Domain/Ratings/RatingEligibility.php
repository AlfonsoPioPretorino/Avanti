<?php

declare(strict_types=1);

namespace App\Domain\Ratings;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Can this user rate (or edit their rating of) this shop now? (docs/09-RATINGS.md §2)
 *
 * - logged in, e-mail verified, not blocked, not deleted;
 * - the shop is public (active + published);
 * - a `customers` profile of the user in the shop (deleted ones too: a shop must not be able to stop a
 *   rating by deleting the profile) with at least one `completed` appointment;
 * - inside the window of the LAST completed visit (RatingWindow): a new visit reopens it.
 *
 * decide() is pure (unit-tested with a fixed clock); for() loads the last visit.
 */
final readonly class RatingEligibility
{
    public const string OK = 'ok';

    public const string GUEST = 'guest';

    public const string UNVERIFIED = 'unverified';

    public const string BLOCKED = 'blocked';

    public const string SHOP_UNAVAILABLE = 'shop_unavailable';

    public const string NO_VISIT = 'no_visit';

    public const string WINDOW_CLOSED = 'window_closed';

    private function __construct(
        public string $status,
        public ?Appointment $lastVisit = null,
        public ?CarbonImmutable $closesAt = null,
    ) {}

    public static function for(?User $user, Shop $shop, ?CarbonImmutable $now = null): self
    {
        $now ??= CarbonImmutable::now();

        if ($user === null) {
            return new self(self::GUEST);
        }

        $lastVisit = self::lastCompletedVisit($user, $shop);

        return self::decide(
            verified: $user->hasVerifiedEmail(),
            blocked: $user->isBlocked() || $user->trashed(),
            shopPublic: $shop->isActive() && $shop->is_published && ! $shop->trashed(),
            lastVisitStart: $lastVisit?->starts_at,
            timezone: $shop->timezone,
            now: $now,
            lastVisit: $lastVisit,
        );
    }

    public static function decide(bool $verified, bool $blocked, bool $shopPublic, ?CarbonImmutable $lastVisitStart, string $timezone, CarbonImmutable $now, ?Appointment $lastVisit = null): self
    {
        if ($blocked) {
            return new self(self::BLOCKED);
        }

        if (! $verified) {
            return new self(self::UNVERIFIED);
        }

        if (! $shopPublic) {
            return new self(self::SHOP_UNAVAILABLE);
        }

        if ($lastVisitStart === null) {
            return new self(self::NO_VISIT);
        }

        $closesAt = RatingWindow::closesAt($lastVisitStart, $timezone);

        return new self($now->lessThan($closesAt) ? self::OK : self::WINDOW_CLOSED, $lastVisit, $closesAt);
    }

    /** The user's most recent completed appointment at the shop, through any of their profiles there. */
    public static function lastCompletedVisit(User $user, Shop $shop): ?Appointment
    {
        return Appointment::query()->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->where('status', AppointmentStatus::Completed->value)
            ->whereIn('customer_id', Customer::query()->withoutGlobalScopes()
                ->select('id')
                ->where('shop_id', $shop->id)
                ->where('user_id', $user->id))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->first();
    }

    public function allowed(): bool
    {
        return $this->status === self::OK;
    }

    /** Italian explanation for anything but OK. */
    public function message(): string
    {
        return __('ratings.eligibility.'.$this->status);
    }
}
