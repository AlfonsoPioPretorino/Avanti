<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RatingReportReason;
use Carbon\CarbonImmutable;
use Database\Factories\RatingReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Segnala" on a rating (docs/09-RATINGS.md §6): one per user per rating. Platform data (no shop_id):
 * created by App\Actions\Rating\ReportRating, resolved by the Super Admin (hide / restore / dismiss).
 *
 * @property int $id
 * @property int $shop_rating_id
 * @property int $reporter_user_id
 * @property RatingReportReason $reason
 * @property string|null $note
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $resolved_by_user_id
 * @property CarbonImmutable|null $created_at
 */
class RatingReport extends Model
{
    /** @use HasFactory<RatingReportFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => RatingReportReason::class,
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ShopRating, $this>
     */
    public function rating(): BelongsTo
    {
        return $this->belongsTo(ShopRating::class, 'shop_rating_id')->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id')->withTrashed();
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }
}
