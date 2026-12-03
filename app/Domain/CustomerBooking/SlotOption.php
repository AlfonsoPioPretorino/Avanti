<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

use App\Domain\Booking\Slot;
use Carbon\CarbonImmutable;

/**
 * A slot as shown to the customer. `key` is the UTC start ("2027-01-11T08:00:00Z"), the only value the
 * browser sends back; it is always re-matched against the engine's server-side slot list.
 */
final readonly class SlotOption
{
    /**
     * @param  list<int>  $staffIds  members who can take it ("anyone": fair order)
     */
    public function __construct(
        public string $key,
        public CarbonImmutable $startsAt,
        public string $label,
        public string $ariaLabel,
        public array $staffIds,
    ) {}

    public static function keyFor(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** Strictly parses a key sent by the browser; null when malformed. */
    public static function parseKey(mixed $key): ?CarbonImmutable
    {
        if (! is_string($key) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $key) !== 1) {
            return null;
        }

        $parsed = CarbonImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $key, 'UTC');

        return $parsed instanceof CarbonImmutable && self::keyFor($parsed) === $key ? $parsed : null;
    }

    public static function fromSlot(Slot $slot, string $label, string $ariaLabel): self
    {
        return new self(self::keyFor($slot->startsAt), $slot->startsAt->utc(), $label, $ariaLabel, $slot->staffIds);
    }
}
