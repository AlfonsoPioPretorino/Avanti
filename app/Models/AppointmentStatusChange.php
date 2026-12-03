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
 * reschedule (`old_starts_at`/`new_starts_at`). Written only by App\Actions\Booking\*.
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

    public function isReschedule(): bool
    {
        return $this->old_starts_at !== null;
    }
}
