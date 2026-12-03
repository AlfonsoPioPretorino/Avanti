<?php

declare(strict_types=1);

namespace App\Domain\CustomerBooking;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * "I miei appuntamenti" (docs/01-PRODUCT-SPEC.md §4.5): the user's appointments across every shop,
 * through their per-shop customer profiles (User::customerProfiles()). Upcoming = active and not
 * started yet; everything else (past, cancelled, completed, no-show) is history.
 */
final class CustomerAppointments
{
    /**
     * @return Collection<int, Appointment>
     */
    public function upcoming(User $user, ?CarbonImmutable $now = null): Collection
    {
        return $this->query($user)
            ->whereIn('status', AppointmentStatus::activeValues())
            ->where('starts_at', '>=', ($now ?? CarbonImmutable::now())->utc())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, Appointment>
     */
    public function history(User $user, int $perPage = 20, ?CarbonImmutable $now = null): LengthAwarePaginator
    {
        $now = ($now ?? CarbonImmutable::now())->utc();

        return $this->query($user)
            ->where(fn (Builder $query) => $query
                ->whereNotIn('status', AppointmentStatus::activeValues())
                ->orWhere('starts_at', '<', $now))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate($perPage, pageName: 'pagina');
    }

    /**
     * @return Builder<Appointment>
     */
    private function query(User $user): Builder
    {
        return Appointment::query()->withoutGlobalScopes()
            ->whereIn('customer_id', Customer::query()->withoutGlobalScopes()->select('id')->where('user_id', $user->getKey()))
            ->with([
                'shop' => fn ($query) => $query->withTrashed(),
                'member' => fn ($query) => $query->withoutGlobalScopes(),
            ]);
    }
}
