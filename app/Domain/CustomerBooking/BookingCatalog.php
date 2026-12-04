<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a customer may pick in the online booking wizard (docs/01-PRODUCT-SPEC.md §4.4), always scoped
 * by the shop being viewed (never by the CurrentShop): active services, and the members eligible for a
 * service online (active, bookable, assigned through staff_service — same rule as AvailabilityLoader).
 *
 * Ids coming from the browser are only ever resolved through this class.
 */
final class BookingCatalog
{
    /** Publicly visible shop (active + published), not soft-deleted. */
    public function isBookable(Shop $shop): bool
    {
        return ! $shop->trashed() && $shop->is_published && $shop->isActive();
    }

    /**
     * Active services in display order (service category order, then the service's own order).
     *
     * @return Collection<int, Service>
     */
    public function services(Shop $shop): Collection
    {
        return $this->activeServices($shop)
            ->with(['category' => fn ($query) => $query->withoutGlobalScopes()])
            ->get()
            ->sortBy(fn (Service $service): array => [
                $service->category === null ? 1 : 0,
                $service->category->sort_order ?? 0,
                $service->service_category_id ?? 0,
                $service->sort_order,
                $service->name,
            ])
            ->values();
    }

    /**
     * Services grouped for display: list of [category name|null, services].
     *
     * @return list<array{name: string|null, services: list<Service>}>
     */
    public function groupedServices(Shop $shop): array
    {
        $groups = [];

        foreach ($this->services($shop) as $service) {
            $key = $service->service_category_id ?? 0;
            $groups[$key] ??= ['name' => $service->category?->name, 'services' => []];
            $groups[$key]['services'][] = $service;
        }

        return array_values($groups);
    }

    public function findService(Shop $shop, mixed $id): ?Service
    {
        $id = self::toId($id);

        return $id === null ? null : $this->activeServices($shop)->whereKey($id)->first();
    }

    /**
     * Members a customer can choose for $service, in display order.
     *
     * @return Collection<int, ShopMember>
     */
    public function eligibleMembers(Shop $shop, Service $service): Collection
    {
        return $this->eligibleMembersQuery($shop, $service)->with('user:id,avatar_path')->get();
    }

    public function findMember(Shop $shop, Service $service, mixed $id): ?ShopMember
    {
        $id = self::toId($id);

        return $id === null ? null : $this->eligibleMembersQuery($shop, $service)->whereKey($id)->first();
    }

    /**
     * @return Builder<Service>
     */
    private function activeServices(Shop $shop): Builder
    {
        return Service::query()->withoutGlobalScopes()
            ->where('services.shop_id', $shop->id)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    /**
     * @return Builder<ShopMember>
     */
    private function eligibleMembersQuery(Shop $shop, Service $service): Builder
    {
        return ShopMember::query()->withoutGlobalScopes()
            ->where('shop_members.shop_id', $shop->id)
            ->where('shop_members.is_active', true)
            ->where('shop_members.is_bookable', true)
            ->whereExists(fn ($query) => $query->from('staff_service')
                ->whereColumn('staff_service.shop_member_id', 'shop_members.id')
                ->where('staff_service.service_id', $service->id)
                ->where('staff_service.shop_id', $shop->id))
            ->when($service->shop_id !== $shop->id, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** Positive integer id from untrusted input, else null. */
    public static function toId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return is_string($value) && preg_match('/^[1-9]\d{0,18}$/', $value) === 1 ? (int) $value : null;
    }
}
