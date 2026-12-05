<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A booked service. Times are UTC; `starts_at`/`ends_at` = service time, `blocked_*` include the
 * service buffers and are what overlap checks use. Price, VAT, name and duration are snapshots.
 *
 * Nothing is mass-assignable: appointments are created and changed ONLY through
 * App\Actions\Booking\* (locking, availability re-check, status history), see docs/04-BOOKING-ENGINE.md.
 *
 * @property int $id
 * @property string $ulid
 * @property int $shop_id
 * @property int $customer_id
 * @property int $service_id
 * @property int $shop_member_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable $blocked_starts_at
 * @property CarbonImmutable $blocked_ends_at
 * @property AppointmentStatus $status
 * @property AppointmentSource $source
 * @property string|null $customer_note
 * @property string|null $internal_note
 * @property int|null $price_cents
 * @property string $vat_rate
 * @property string $service_name
 * @property int $duration_minutes
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $reminder_sent_at
 * @property CarbonImmutable|null $rating_invited_at
 * @property int|null $created_by_user_id
 */
class Appointment extends Model
{
    use BelongsToShop;

    /** @use HasFactory<AppointmentFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'blocked_starts_at' => 'immutable_datetime',
            'blocked_ends_at' => 'immutable_datetime',
            'reminder_sent_at' => 'immutable_datetime',
            'rating_invited_at' => 'immutable_datetime',
            'status' => AppointmentStatus::class,
            'source' => AppointmentSource::class,
            'price_cents' => 'integer',
            'vat_rate' => 'decimal:2',
            'duration_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    /**
     * @return BelongsTo<ShopMember, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(ShopMember::class, 'shop_member_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * History, oldest first.
     *
     * @return HasMany<AppointmentStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(AppointmentStatusChange::class)->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    /**
     * Pending or confirmed (these block the calendar).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', AppointmentStatus::activeValues());
    }

    /**
     * Appointments a member may see on the shop side: all of the shop for owners and staff with
     * `view_all_calendars` / `manage_all_appointments`, otherwise only their own. Mirrors
     * AppointmentPolicy::view — use it for every calendar/list/dashboard query.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, ShopMember $membership): Builder
    {
        $query->where('appointments.shop_id', $membership->shop_id);

        if ($membership->hasPermission(StaffPermission::ViewAllCalendars) || $membership->hasPermission(StaffPermission::ManageAllAppointments)) {
            return $query;
        }

        return $membership->exists
            ? $query->where('appointments.shop_member_id', $membership->getKey())
            : $query->whereRaw('1 = 0');
    }

    /**
     * Blocked interval overlapping the half-open UTC range [$start, $end).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeBlockingBetween(Builder $query, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $query->where('blocked_starts_at', '<', $end->utc())->where('blocked_ends_at', '>', $start->utc());
    }
}
