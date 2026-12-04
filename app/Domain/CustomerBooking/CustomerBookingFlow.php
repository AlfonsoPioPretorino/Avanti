<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

use App\Actions\Booking\CancelAppointment;
use App\Actions\Booking\CreateAppointment;
use App\Actions\Booking\RescheduleAppointment;
use App\Actions\Customer\ResolveCustomerForUser;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Customer-side writes (docs/01-PRODUCT-SPEC.md §4.4–4.5): book online, reschedule and cancel from
 * "my appointments". Everything goes through App\Actions\Booking\* (locks + re-validation); this class
 * only prepares the inputs and maps the engine's exceptions to Italian messages.
 *
 * Callers authorise first (AppointmentPolicy::*AsCustomer) and resolve ids through BookingCatalog and
 * CustomerSlots::find — never from raw browser input.
 */
final class CustomerBookingFlow
{
    /** Booking attempts per user per hour (docs/02-ARCHITECTURE.md §7). */
    public const int MAX_ATTEMPTS_PER_HOUR = 10;

    public function __construct(
        private readonly BookingCatalog $catalog,
        private readonly ResolveCustomerForUser $resolveCustomer,
        private readonly CreateAppointment $createAppointment,
        private readonly RescheduleAppointment $rescheduleAppointment,
        private readonly CancelAppointment $cancelAppointment,
    ) {}

    /**
     * @param  ShopMember|null  $member  null = "anyone"
     */
    public function book(Shop $shop, Service $service, ?ShopMember $member, SlotOption $slot, User $user, ?string $note): CustomerBookingResult
    {
        if (! $user->hasVerifiedEmail()) {
            return CustomerBookingResult::error(__('booking.errors.'.BookingRuleViolation::UNVERIFIED_CUSTOMER));
        }

        $limiterKey = 'customer-booking:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ATTEMPTS_PER_HOUR)) {
            return CustomerBookingResult::error(__('booking_flow.errors.too_many_attempts'));
        }
        RateLimiter::hit($limiterKey, 3600);

        $customer = $this->resolveCustomer->handle($shop, $user);

        try {
            return CustomerBookingResult::ok($this->createAppointment->handle(
                $service,
                $customer,
                $slot->startsAt,
                $member,
                AppointmentSource::Online,
                $user,
                $note,
            ));
        } catch (SlotNoLongerAvailable) {
            $this->forgetUnusedProfile($customer);

            return CustomerBookingResult::slotTaken();
        } catch (BookingRuleViolation $exception) {
            $this->forgetUnusedProfile($customer);

            return CustomerBookingResult::error(__('booking.errors.'.$exception->reason));
        }
    }

    /**
     * Customer reschedule to a slot of the same service. $member = the member chosen in the picker,
     * null = "anyone" (keeps the current member when it can take the slot, else the slot's next member).
     */
    public function reschedule(Appointment $appointment, ?ShopMember $member, SlotOption $slot, User $user): CustomerBookingResult
    {
        $shop = Shop::query()->findOrFail($appointment->shop_id);
        $service = $this->catalog->findService($shop, $appointment->service_id);

        if ($service === null) {
            return CustomerBookingResult::error(__('booking.errors.'.BookingRuleViolation::SERVICE_UNAVAILABLE));
        }

        $candidates = $member !== null ? [(int) $member->id] : $slot->staffIds;
        // Prefer staying with the same person.
        usort($candidates, fn (int $a, int $b): int => (int) ($b === $appointment->shop_member_id) <=> (int) ($a === $appointment->shop_member_id));

        foreach ($candidates as $memberId) {
            $target = $memberId === $appointment->shop_member_id ? null : $this->catalog->findMember($shop, $service, $memberId);

            if ($target === null && $memberId !== $appointment->shop_member_id) {
                continue;
            }

            try {
                return CustomerBookingResult::ok($this->rescheduleAppointment->handle($appointment, $slot->startsAt, $target, $user, byCustomer: true));
            } catch (SlotNoLongerAvailable) {
                continue;
            } catch (BookingRuleViolation $exception) {
                if ($member === null && $exception->reason === BookingRuleViolation::STAFF_NOT_ELIGIBLE) {
                    continue;
                }

                return CustomerBookingResult::error(__('booking.errors.'.$exception->reason));
            }
        }

        return CustomerBookingResult::slotTaken();
    }

    public function cancel(Appointment $appointment, User $user, ?string $reason): CustomerBookingResult
    {
        try {
            return CustomerBookingResult::ok($this->cancelAppointment->handle($appointment, $user, byCustomer: true, reason: $reason));
        } catch (BookingRuleViolation $exception) {
            return CustomerBookingResult::error(__('booking.errors.'.$exception->reason));
        }
    }

    /** Data minimisation: a profile created just for a booking that failed is not kept. */
    private function forgetUnusedProfile(Customer $customer): void
    {
        if ($customer->wasRecentlyCreated && ! $customer->appointments()->withoutGlobalScopes()->exists()) {
            $customer->forceDelete();
        }
    }

    /**
     * The customer may cancel: inside the notice window, or — for a request the shop has not
     * confirmed yet — until it starts (same rule as CancelAppointment).
     */
    public static function canCancel(Appointment $appointment, Shop $shop, ?CarbonImmutable $now = null): bool
    {
        if ($appointment->status === AppointmentStatus::Pending) {
            return ($now ?? CarbonImmutable::now())->lessThanOrEqualTo($appointment->starts_at);
        }

        return self::withinNotice($appointment, $shop, $now);
    }

    /** Still inside the online change window (docs/04-BOOKING-ENGINE.md §5): now <= starts_at − notice. */
    public static function withinNotice(Appointment $appointment, Shop $shop, ?CarbonImmutable $now = null): bool
    {
        $deadline = $appointment->starts_at->subHours($shop->booking_settings->cancellationNoticeHours);

        return ($now ?? CarbonImmutable::now())->lessThanOrEqualTo($deadline);
    }
}
