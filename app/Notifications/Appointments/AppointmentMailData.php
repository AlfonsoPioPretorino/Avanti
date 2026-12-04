<?php

declare(strict_types=1);

namespace App\Notifications\Appointments;

use App\Domain\CustomerBooking\AppointmentIcs;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Support\DateFormat;
use App\Support\Money;
use App\Support\Phone;
use Carbon\CarbonInterface;

/**
 * Everything an appointment e-mail shows, loaded when the queued mail is rendered (no tenant context
 * in the worker: every query is explicit and ignores global scopes). Times are converted to the shop
 * timezone only here; the service name, duration and price are the appointment's snapshots.
 */
final readonly class AppointmentMailData
{
    private function __construct(
        public Appointment $appointment,
        public Shop $shop,
        public ?string $staffName,
        public ?Customer $customer,
        public ?User $customerUser,
    ) {}

    public static function for(Appointment $appointment): self
    {
        $shop = Shop::withTrashed()->findOrFail($appointment->shop_id);
        $staffName = ShopMember::query()->withoutGlobalScopes()->whereKey($appointment->shop_member_id)->value('display_name');
        $customer = Customer::query()->withoutGlobalScopes()->withTrashed()->find($appointment->customer_id);
        $user = $customer?->user_id !== null ? User::withTrashed()->find($customer->user_id) : null;

        return new self($appointment, $shop, is_string($staffName) ? $staffName : null, $customer, $user);
    }

    /** "martedì 12/01/2027 alle 15:00" in the shop timezone. */
    public function when(?CarbonInterface $at = null): string
    {
        $at ??= $this->appointment->starts_at;

        return __('notifications.when', [
            'date' => DateFormat::weekdayDate($at, $this->shop->timezone),
            'time' => DateFormat::time($at, $this->shop->timezone),
        ]);
    }

    /** "martedì 12/01 alle 15:00" (subjects). */
    public function short(): string
    {
        return __('notifications.when_short', [
            'day' => DateFormat::weekdayDayMonth($this->appointment->starts_at, $this->shop->timezone),
            'time' => DateFormat::time($this->appointment->starts_at, $this->shop->timezone),
        ]);
    }

    public function price(): string
    {
        return $this->appointment->price_cents === null
            ? __('notifications.details.price_on_request')
            : Money::format($this->appointment->price_cents);
    }

    /** Name shown to the shop: the account's name for linked customers, else the profile's ("Cliente eliminato" once anonymised). */
    public function customerName(): string
    {
        if ($this->customerUser !== null && ! $this->customerUser->trashed()) {
            return $this->customerUser->full_name;
        }

        return $this->customer->full_name ?? '';
    }

    /** First name for the customer greeting, null when unknown. */
    public function customerFirstName(): ?string
    {
        $name = $this->customerUser !== null ? $this->customerUser->first_name : $this->customer?->first_name;

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    public function customerPhone(): ?string
    {
        $phone = $this->customerUser !== null ? $this->customerUser->phone : $this->customer?->phone;

        return is_string($phone) && $phone !== '' ? (Phone::formatInternational($phone) ?? $phone) : null;
    }

    public function customerEmail(): ?string
    {
        $email = $this->customerUser !== null ? $this->customerUser->email : $this->customer?->email;

        return is_string($email) && $email !== '' && ! str_ends_with($email, '.invalid') ? $email : null;
    }

    /** Detail page in "I miei appuntamenti", only for customers with an account. */
    public function accountUrl(): ?string
    {
        return $this->customerUser !== null ? route('account.appointments.show', $this->appointment) : null;
    }

    public function calendarUrl(): string
    {
        return route('shop.calendar.index', $this->shop);
    }

    /** Booking wizard of the shop, only while it is public. */
    public function bookAgainUrl(): ?string
    {
        return $this->shop->isActive() && $this->shop->is_published && ! $this->shop->trashed()
            ? route('booking.create', $this->shop)
            : null;
    }

    public function shopPhone(): ?string
    {
        $phone = $this->shop->getAttribute('phone');

        return is_string($phone) && $phone !== '' ? (Phone::formatInternational($phone) ?? $phone) : null;
    }

    /** "Barberia Rossi, Via Roma 1, 00100 Roma (RM)" */
    public function location(): string
    {
        return AppointmentIcs::address($this->shop);
    }

    public function accent(): ?string
    {
        $accent = $this->shop->getAttribute('accent_color');

        return is_string($accent) ? $accent : null;
    }

    public function ics(): string
    {
        return AppointmentIcs::render($this->appointment, $this->shop, $this->staffName, $this->accountUrl());
    }

    public function icsFilename(): string
    {
        return AppointmentIcs::filename($this->appointment, $this->shop);
    }

    /**
     * Panel rows for the customer: service, time, staff, place, phone, price.
     *
     * @return array<string, string>
     */
    public function customerDetails(?CarbonInterface $previousStartsAt = null): array
    {
        return array_filter([
            __('notifications.details.service') => $this->appointment->service_name,
            __($previousStartsAt !== null ? 'notifications.details.new_when' : 'notifications.details.when') => $this->when(),
            __('notifications.details.previous_when') => $previousStartsAt !== null ? $this->when($previousStartsAt) : null,
            __('notifications.details.staff') => $this->staffName,
            __('notifications.details.shop') => $this->location(),
            __('notifications.details.phone') => $this->shopPhone(),
            __('notifications.details.price') => $this->price(),
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * Panel rows for the shop: customer and contacts, service, time, staff, price, customer note.
     *
     * @return array<string, string>
     */
    public function shopDetails(?CarbonInterface $previousStartsAt = null): array
    {
        return array_filter([
            __('notifications.details.customer') => $this->customerName(),
            __('notifications.details.customer_phone') => $this->customerPhone(),
            __('notifications.details.customer_email') => $this->customerEmail(),
            __('notifications.details.service') => $this->appointment->service_name,
            __($previousStartsAt !== null ? 'notifications.details.new_when' : 'notifications.details.when') => $this->when(),
            __('notifications.details.previous_when') => $previousStartsAt !== null ? $this->when($previousStartsAt) : null,
            __('notifications.details.staff') => $this->staffName,
            __('notifications.details.price') => $this->price(),
            __('notifications.details.customer_note') => $this->appointment->customer_note,
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }
}
