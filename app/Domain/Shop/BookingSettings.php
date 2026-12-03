<?php

declare(strict_types=1);

namespace App\Domain\Shop;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use JsonSerializable;

/**
 * Per-shop booking rules (docs/03-DATA-MODEL.md, `shops.booking_settings`).
 *
 * Immutable: use `with()` to derive a changed copy. Missing keys in the stored JSON fall back to
 * the defaults below, so adding a new setting never needs a data migration.
 *
 * @implements Arrayable<string, bool|int|null>
 */
final readonly class BookingSettings implements Arrayable, Castable, JsonSerializable
{
    public const array DEFAULTS = [
        'auto_confirm' => true,
        'cancellation_notice_hours' => 24,
        'booking_horizon_days' => 60,
        'min_lead_time_minutes' => 60,
        'slot_interval_minutes' => 15,
        'max_future_bookings_per_customer' => 3,
        'auto_complete_after_hours' => 12,
    ];

    public function __construct(
        public bool $autoConfirm = true,
        public int $cancellationNoticeHours = 24,
        public int $bookingHorizonDays = 60,
        public int $minLeadTimeMinutes = 60,
        public int $slotIntervalMinutes = 15,
        public int $maxFutureBookingsPerCustomer = 3,
        /** Null = never auto-complete past appointments. */
        public ?int $autoCompleteAfterHours = 12,
    ) {}

    public static function defaults(): self
    {
        return new self;
    }

    /**
     * Builds the settings from a (possibly partial) snake_case array; unknown keys are ignored.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $data = array_replace(self::DEFAULTS, array_intersect_key($data, self::DEFAULTS));

        return new self(
            autoConfirm: (bool) $data['auto_confirm'],
            cancellationNoticeHours: self::toInt($data['cancellation_notice_hours']),
            bookingHorizonDays: self::toInt($data['booking_horizon_days']),
            minLeadTimeMinutes: self::toInt($data['min_lead_time_minutes']),
            slotIntervalMinutes: self::toInt($data['slot_interval_minutes']),
            maxFutureBookingsPerCustomer: self::toInt($data['max_future_bookings_per_customer']),
            autoCompleteAfterHours: $data['auto_complete_after_hours'] === null
                ? null
                : self::toInt($data['auto_complete_after_hours']),
        );
    }

    /**
     * Returns a copy with the given snake_case keys replaced.
     *
     * @param  array<string, mixed>  $changes
     */
    public function with(array $changes): self
    {
        return self::fromArray(array_replace($this->toArray(), $changes));
    }

    /**
     * @return array<string, bool|int|null>
     */
    public function toArray(): array
    {
        return [
            'auto_confirm' => $this->autoConfirm,
            'cancellation_notice_hours' => $this->cancellationNoticeHours,
            'booking_horizon_days' => $this->bookingHorizonDays,
            'min_lead_time_minutes' => $this->minLeadTimeMinutes,
            'slot_interval_minutes' => $this->slotIntervalMinutes,
            'max_future_bookings_per_customer' => $this->maxFutureBookingsPerCustomer,
            'auto_complete_after_hours' => $this->autoCompleteAfterHours,
        ];
    }

    /**
     * @return array<string, bool|int|null>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param  array<array-key, mixed>  $arguments
     * @return CastsAttributes<BookingSettings, BookingSettings|array<string, mixed>|null>
     */
    public static function castUsing(array $arguments): CastsAttributes
    {
        return new class implements CastsAttributes
        {
            /**
             * @param  array<string, mixed>  $attributes
             */
            public function get(Model $model, string $key, mixed $value, array $attributes): BookingSettings
            {
                $decoded = is_string($value) ? json_decode($value, true) : null;

                return BookingSettings::fromArray(is_array($decoded) ? $decoded : []);
            }

            /**
             * @param  array<string, mixed>  $attributes
             * @return array<string, string>
             */
            public function set(Model $model, string $key, mixed $value, array $attributes): array
            {
                $settings = match (true) {
                    $value instanceof BookingSettings => $value,
                    is_array($value) => BookingSettings::fromArray($value),
                    $value === null => BookingSettings::defaults(),
                    default => throw new InvalidArgumentException('Booking settings must be an array or a BookingSettings instance.'),
                };

                return [$key => (string) json_encode($settings->toArray())];
            }
        };
    }

    private static function toInt(mixed $value): int
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Booking setting values must be numeric.');
        }

        return (int) $value;
    }
}
