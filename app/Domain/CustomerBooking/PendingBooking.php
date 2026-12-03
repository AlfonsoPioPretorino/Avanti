<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * The wizard selection kept in the session while a guest logs in / registers / verifies the email
 * (docs/01-PRODUCT-SPEC.md §4.4). Only ids and the slot key are stored: everything is re-resolved and
 * re-validated when restored. Expires after TTL_MINUTES; consumed (forgotten) when restored.
 */
final readonly class PendingBooking
{
    public const string SESSION_KEY = 'booking_flow.pending';

    public const int TTL_MINUTES = 120;

    public function __construct(
        public int $shopId,
        public int $serviceId,
        public ?int $memberId,
        public string $slotKey,
        public string $note,
        public CarbonImmutable $savedAt,
    ) {}

    public function store(Session $session): void
    {
        $session->put(self::SESSION_KEY, [
            'shop_id' => $this->shopId,
            'service_id' => $this->serviceId,
            'member_id' => $this->memberId,
            'slot' => $this->slotKey,
            'note' => $this->note,
            'saved_at' => $this->savedAt->utc()->getTimestamp(),
        ]);
    }

    /** Takes the pending selection for $shop out of the session (null when absent, expired or for another shop). */
    public static function pull(Session $session, Shop $shop, ?CarbonImmutable $now = null): ?self
    {
        $data = $session->get(self::SESSION_KEY);

        if (! is_array($data) || ($data['shop_id'] ?? null) !== $shop->id) {
            return null;
        }

        $session->forget(self::SESSION_KEY);

        $savedAt = is_int($data['saved_at'] ?? null) ? CarbonImmutable::createFromTimestampUTC($data['saved_at']) : null;
        $serviceId = BookingCatalog::toId($data['service_id'] ?? null);
        $memberId = $data['member_id'] ?? null;

        if ($savedAt === null || $serviceId === null || ! is_string($data['slot'] ?? null)
            || ($memberId !== null && BookingCatalog::toId($memberId) === null)
            || $savedAt->addMinutes(self::TTL_MINUTES)->isBefore($now ?? CarbonImmutable::now())) {
            return null;
        }

        return new self($shop->id, $serviceId, $memberId === null ? null : (int) $memberId, $data['slot'], is_string($data['note'] ?? null) ? $data['note'] : '', $savedAt);
    }
}
