<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use Carbon\CarbonImmutable;
use Database\Factories\TimeOffFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An absence of a shop member: UTC instants, half-open [starts_at, ends_at).
 * Created by App\Actions\Hours\CreateTimeOff from shop-local input.
 *
 * @property int $id
 * @property int $shop_id
 * @property int $shop_member_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $reason
 */
#[Fillable(['starts_at', 'ends_at', 'reason'])]
class TimeOff extends Model
{
    use BelongsToShop;

    /** @use HasFactory<TimeOffFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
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
