<?php

declare(strict_types=1);

namespace App\Actions\Hours;

use App\Domain\Hours\LocalDateTime;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Adds an absence for a member from shop-local input ("Y-m-d" + "H:i" in the SHOP timezone),
 * stored as UTC instants [starts_at, ends_at). DST handling: see App\Domain\Hours\LocalDateTime.
 * Authorisation is the caller's job (TimeOffPolicy::create).
 */
final class CreateTimeOff
{
    public function handle(
        ShopMember $member,
        string $startDate,
        string $startTime,
        string $endDate,
        string $endTime,
        ?string $reason = null,
    ): TimeOff {
        $timezone = Shop::query()->findOrFail($member->shop_id)->timezone;

        $startsAt = LocalDateTime::toUtc($startDate, $startTime, $timezone);
        $endsAt = LocalDateTime::toUtc($endDate, $endTime, $timezone);

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw new InvalidArgumentException('Time off must end after it starts.');
        }

        $timeOff = new TimeOff([
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
        ]);
        $timeOff->shop_id = $member->shop_id;
        $timeOff->shop_member_id = $member->id;
        $timeOff->save();

        return $timeOff;
    }

    /**
     * Whole local days: from local midnight of $startDate to local midnight after $endDate.
     */
    public function wholeDays(ShopMember $member, string $startDate, string $endDate, ?string $reason = null): TimeOff
    {
        // Calendar arithmetic on the date only (no timezone involved): 2027-03-28 -> 2027-03-29.
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $endDate, 'UTC');

        if (! $end instanceof CarbonImmutable || $end->format('Y-m-d') !== $endDate) {
            throw new InvalidArgumentException("Invalid date [{$endDate}].");
        }

        $dayAfter = $end->addDay()->format('Y-m-d');

        return $this->handle($member, $startDate, '00:00', $dayAfter, '00:00', $reason);
    }
}
