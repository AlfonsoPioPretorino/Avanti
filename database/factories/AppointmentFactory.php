<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only: bypasses the booking engine (no availability check, no history row).
 * Defaults to a confirmed 30-minute online appointment tomorrow at 10:00 UTC, with customer,
 * service and member in the same shop. Use `at()` / `forMember()` / `forService()` to place it.
 *
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = CarbonImmutable::now('UTC')->addDay()->setTime(10, 0);

        return [
            'shop_id' => Shop::factory(),
            'customer_id' => fn (array $a) => Customer::factory()->state(['shop_id' => $a['shop_id']]),
            'service_id' => fn (array $a) => Service::factory()->state(['shop_id' => $a['shop_id'], 'duration_minutes' => 30, 'buffer_before_minutes' => 0, 'buffer_after_minutes' => 0]),
            'shop_member_id' => fn (array $a) => ShopMember::factory()->state(['shop_id' => $a['shop_id']]),
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(30),
            'blocked_starts_at' => $start,
            'blocked_ends_at' => $start->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
            'source' => AppointmentSource::Online,
            'price_cents' => 2500,
            'vat_rate' => '22.00',
            'service_name' => 'Taglio uomo',
            'duration_minutes' => 30,
        ];
    }

    /**
     * Service time [$start, $start + duration), blocked time including the given buffers.
     */
    public function at(CarbonImmutable|string $start, int $durationMinutes = 30, int $bufferBefore = 0, int $bufferAfter = 0): static
    {
        $start = (is_string($start) ? CarbonImmutable::parse($start, 'UTC') : $start)->utc();

        return $this->state(fn (array $attributes) => [
            'starts_at' => $start,
            'ends_at' => $start->addMinutes($durationMinutes),
            'blocked_starts_at' => $start->subMinutes($bufferBefore),
            'blocked_ends_at' => $start->addMinutes($durationMinutes + $bufferAfter),
            'duration_minutes' => $durationMinutes,
        ]);
    }

    public function forMember(ShopMember $member): static
    {
        return $this->state(fn (array $attributes) => ['shop_id' => $member->shop_id, 'shop_member_id' => $member->id]);
    }

    public function forService(Service $service): static
    {
        return $this->state(fn (array $attributes) => [
            'shop_id' => $service->shop_id,
            'service_id' => $service->id,
            'service_name' => $service->name,
            'price_cents' => $service->price_cents,
            'vat_rate' => $service->vat_rate,
        ]);
    }

    public function forCustomer(Customer $customer): static
    {
        return $this->state(fn (array $attributes) => ['shop_id' => $customer->shop_id, 'customer_id' => $customer->id]);
    }

    public function status(AppointmentStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }

    public function pending(): static
    {
        return $this->status(AppointmentStatus::Pending);
    }

    public function manual(): static
    {
        return $this->state(fn (array $attributes) => ['source' => AppointmentSource::Manual]);
    }
}
