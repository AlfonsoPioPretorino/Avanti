<?php

declare(strict_types=1);

namespace App\Actions\Booking;

use App\Domain\Booking\AvailabilityConflict;
use App\Domain\Booking\AvailabilityLoader;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\ConflictChecker;
use App\Domain\Booking\Interval;
use App\Domain\Booking\ServiceTiming;
use App\Domain\Booking\SlotFinder;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentBooked;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The ONLY way to create an appointment (online and manual), docs/04-BOOKING-ENGINE.md §4.
 * CONTRACT — signature is fixed.
 * Authorisation is the caller's job (AppointmentPolicy), incl. `doubleBook` for $allowDoubleBooking.
 *
 * Inside ONE transaction per candidate member: lock customer row → lock member row → re-check the
 * rules (availability, eligibility, future-bookings limit) → insert appointment + history row.
 * "Anyone": candidates in fair order, each tried in its own transaction. AppointmentBooked is
 * dispatched after commit.
 */
final class CreateAppointment
{
    private readonly AvailabilityLoader $loader;

    private readonly ConflictChecker $checker;

    private readonly BookingGuard $guard;

    public function __construct(?AvailabilityLoader $loader = null, ?ConflictChecker $checker = null, ?BookingGuard $guard = null)
    {
        $this->loader = $loader ?? new AvailabilityLoader;
        $this->checker = $checker ?? new ConflictChecker;
        $this->guard = $guard ?? new BookingGuard;
    }

    /**
     * @param  CarbonImmutable  $startsAt  service start (UTC instant)
     * @param  ShopMember|null  $member  null = "anyone" (online only)
     * @param  bool  $overrideAvailability  manual only: skip hours/closure/time-off/past checks
     * @param  bool  $allowDoubleBooking  manual only: skip the overlap check (explicitly confirmed)
     *
     * @throws SlotNoLongerAvailable
     * @throws BookingRuleViolation
     */
    public function handle(
        Service $service,
        Customer $customer,
        CarbonImmutable $startsAt,
        ?ShopMember $member,
        AppointmentSource $source,
        ?User $actor,
        ?string $customerNote = null,
        ?string $internalNote = null,
        bool $overrideAvailability = false,
        bool $allowDoubleBooking = false,
    ): Appointment {
        $online = $source === AppointmentSource::Online;

        if ($online) {
            [$overrideAvailability, $allowDoubleBooking] = [false, false];
        } elseif ($member === null) {
            throw new InvalidArgumentException('Manual bookings need a member ("anyone" is online only).');
        }

        if ($customer->shop_id !== $service->shop_id || ($member !== null && $member->shop_id !== $service->shop_id)) {
            throw new BookingRuleViolation(BookingRuleViolation::WRONG_SHOP);
        }

        if (! $service->is_active || $service->trashed()) {
            throw new BookingRuleViolation(BookingRuleViolation::SERVICE_UNAVAILABLE);
        }

        if ($online && ! ($customer->user()->first()?->hasVerifiedEmail() ?? false)) {
            throw new BookingRuleViolation(BookingRuleViolation::UNVERIFIED_CUSTOMER);
        }

        $shop = Shop::query()->findOrFail($service->shop_id);
        $startsAt = $startsAt->utc();
        $timing = ServiceTiming::fromService($service);
        $blocked = $timing->blockedFor($startsAt);
        $now = CarbonImmutable::now();

        $conflicts = [];
        $candidates = $member !== null
            ? [(int) $member->id]
            : $this->anyoneCandidates($shop, $service, $startsAt, $blocked, $now, $conflicts);

        foreach ($candidates as $memberId) {
            try {
                $appointment = app(CurrentShop::class)->runAs($shop, fn (): Appointment => DB::transaction(fn (): Appointment => $this->book(
                    $shop, $service, $customer, $memberId, $startsAt, $timing, $blocked, $source, $actor,
                    $customerNote, $internalNote, $overrideAvailability, $allowDoubleBooking, $now,
                )));
            } catch (SlotNoLongerAvailable $e) {
                $conflicts = [...$conflicts, ...$e->conflicts];

                continue;
            } catch (BookingRuleViolation $e) {
                // "Anyone": a member that just became ineligible is skipped; a chosen member is an error.
                if ($member === null && $e->reason === BookingRuleViolation::STAFF_NOT_ELIGIBLE) {
                    continue;
                }

                throw $e;
            }

            AppointmentBooked::dispatch($appointment);

            return $appointment;
        }

        throw new SlotNoLongerAvailable(array_values(array_filter(
            AvailabilityConflict::cases(),
            fn (AvailabilityConflict $c): bool => in_array($c, $conflicts, true),
        )));
    }

    /**
     * Members who could take the slot right now (no locks), in fair order.
     *
     * @param  list<AvailabilityConflict>  $conflicts  receives why the other members can't
     * @return list<int>
     */
    private function anyoneCandidates(Shop $shop, Service $service, CarbonImmutable $startsAt, Interval $blocked, CarbonImmutable $now, array &$conflicts): array
    {
        $date = $startsAt->setTimezone($shop->timezone)->format('Y-m-d');
        $data = $this->loader->forService($shop, $service, null, $date, $date);
        $candidates = [];

        foreach (SlotFinder::fairOrder($data->shop, $data->staff, $date) as $staff) {
            $found = $this->checker->check($data->shop, $staff, $blocked, $startsAt, true, $now);

            if ($found === []) {
                $candidates[] = $staff->memberId;
            } else {
                $conflicts = [...$conflicts, ...$found];
            }
        }

        return $candidates;
    }

    private function book(
        Shop $shop,
        Service $service,
        Customer $customer,
        int $memberId,
        CarbonImmutable $startsAt,
        ServiceTiming $timing,
        Interval $blocked,
        AppointmentSource $source,
        ?User $actor,
        ?string $customerNote,
        ?string $internalNote,
        bool $override,
        bool $allowDoubleBooking,
        CarbonImmutable $now,
    ): Appointment {
        $online = $source === AppointmentSource::Online;

        $this->guard->lockCustomer((int) $customer->id);
        $this->guard->lockMember($shop->id, $memberId, $online ? (int) $service->id : null);

        if ($online) {
            $future = Appointment::query()->withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->active()
                ->where('starts_at', '>', $now->utc())
                ->count();

            if ($future >= $shop->booking_settings->maxFutureBookingsPerCustomer) {
                throw new BookingRuleViolation(BookingRuleViolation::TOO_MANY_FUTURE_BOOKINGS);
            }
        }

        // Re-check AFTER the lock: anything committed by a concurrent booking is visible now.
        $data = $this->loader->forMember($shop, $memberId, $blocked);
        $staff = $data->member($memberId);
        $conflicts = $staff === null ? [] : $this->checker->check($data->shop, $staff, $blocked, $startsAt, $online, $now);
        $blocking = $this->guard->blocking($conflicts, $online, $override, $allowDoubleBooking);

        if ($blocking !== []) {
            throw new SlotNoLongerAvailable($blocking);
        }

        $status = ! $online || $shop->booking_settings->autoConfirm ? AppointmentStatus::Confirmed : AppointmentStatus::Pending;

        $appointment = new Appointment;
        $appointment->forceFill([
            'shop_id' => $shop->id,
            'customer_id' => $customer->id,
            'service_id' => $service->id,
            'shop_member_id' => $memberId,
            'starts_at' => $startsAt,
            'ends_at' => $timing->serviceEnd($startsAt),
            'blocked_starts_at' => $blocked->start,
            'blocked_ends_at' => $blocked->end,
            'status' => $status,
            'source' => $source,
            'customer_note' => BookingGuard::clean($customerNote, 500),
            'internal_note' => BookingGuard::clean($internalNote),
            'price_cents' => $service->price_cents,
            'vat_rate' => $service->vat_rate,
            'service_name' => $service->name,
            'duration_minutes' => $timing->durationMinutes,
            'created_by_user_id' => $actor?->id,
        ])->save();

        $this->guard->recordHistory($appointment, null, $status, $actor);

        return $appointment;
    }
}
