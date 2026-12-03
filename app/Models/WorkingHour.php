<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use Database\Factories\WorkingHourFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One working range of a shop member on an ISO weekday (local TIME, shop timezone).
 * Written only by App\Actions\Hours\SaveWorkingHours.
 *
 * @property int $id
 * @property int $shop_id
 * @property int $shop_member_id
 * @property int $day_of_week 1 = Monday … 7 = Sunday
 * @property string $starts_at "HH:MM:SS"
 * @property string $ends_at "HH:MM:SS"
 */
#[Fillable(['day_of_week', 'starts_at', 'ends_at'])]
class WorkingHour extends Model
{
    use BelongsToShop;

    /** @use HasFactory<WorkingHourFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ShopMember, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(ShopMember::class, 'shop_member_id');
    }
}
