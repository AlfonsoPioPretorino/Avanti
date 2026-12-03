<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DomainException;

/**
 * A booking rule other than slot availability was broken. `reason` is a stable code that UIs map to
 * `__('booking.errors.<reason>')`.
 */
final class BookingRuleViolation extends DomainException
{
    public const string TOO_MANY_FUTURE_BOOKINGS = 'too_many_future_bookings';

    public const string NOTICE_PERIOD_PASSED = 'notice_period_passed';

    public const string INVALID_TRANSITION = 'invalid_transition';

    public const string NOT_STARTED_YET = 'not_started_yet';

    public const string NOT_ACTIVE = 'not_active';

    public const string UNVERIFIED_CUSTOMER = 'unverified_customer';

    public const string STAFF_NOT_ELIGIBLE = 'staff_not_eligible';

    public const string WRONG_SHOP = 'wrong_shop';

    public const string INVALID_DURATION = 'invalid_duration';

    /** The service is inactive or deleted. */
    public const string SERVICE_UNAVAILABLE = 'service_unavailable';

    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : "Booking rule violated: {$reason}.");
    }
}
