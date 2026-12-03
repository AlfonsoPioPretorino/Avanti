<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * What AvailabilityLoader fetched for a shop and a local date range: the shop calendar and the
 * members (ordered by sort_order, id).
 */
final readonly class AvailabilityData
{
    /**
     * @param  list<StaffCalendar>  $staff
     */
    public function __construct(
        public ShopCalendar $shop,
        public array $staff,
    ) {}

    public function member(int $memberId): ?StaffCalendar
    {
        foreach ($this->staff as $staff) {
            if ($staff->memberId === $memberId) {
                return $staff;
            }
        }

        return null;
    }
}
