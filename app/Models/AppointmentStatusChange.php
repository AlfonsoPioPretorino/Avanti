<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use App\Enums\AppointmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only history row of an appointment: creation (`from_status` null), status change or
 * reschedule (`old_starts_at`/`new_starts_at`, plus `old_shop_member_id`/`new_shop_member_id` when the
 * appointment changed member). Written only by App\Actions\Booking\*.
 *
 * @property int $id
 * @property int $shop_id
 * @property int $appointment_id
 * @property AppointmentStatus|null $from_status
 * @property AppointmentStatus $to_status
 * @property int|null $changed_by_user_id
 * @property string|null $reason
 * @property CarbonImmutable|null $old_starts_at
 * @property CarbonImmutable|null $new_starts_at
 * @property int|null $old_shop_member_id
 * @property int|null $new_shop_member_id
 * @property CarbonImmutable $created_at
 */
class AppointmentStatusChange extends Model
{
    use BelongsToShop;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => AppointmentStatus::class,
            'to_status' => AppointmentStatus::class,
            'old_starts_at' => 'immutable_datetime',
            'new_starts_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    /**
     * @return BelongsTo<ShopMember, $this>
     */
    public function oldMember(): BelongsTo
    {
        return $this->belongsTo(ShopMember::class, 'old_shop_member_id');
    }

    /**
     * @return BelongsTo<ShopMember, $this>
     */
    public function newMember(): BelongsTo
    {
        return $this->belongsTo(ShopMember::class, 'new_shop_member_id');
    }

    public function isReschedule(): bool
    {
        return $this->old_starts_at !== null;
    }

    /** The start time changed (a reschedule row may only reassign the member). */
    public function isMove(): bool
    {
        return $this->old_starts_at !== null && ! $this->old_starts_at->equalTo($this->new_starts_at ?? $this->old_starts_at);
    }

    public function isReassignment(): bool
    {
        return $this->new_shop_member_id !== null && $this->new_shop_member_id !== $this->old_shop_member_id;
    }
}
