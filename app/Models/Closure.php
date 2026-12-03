<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use App\Enums\ClosureSource;
use Carbon\CarbonImmutable;
use Database\Factories\ClosureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A whole-day shop closure. `starts_on`/`ends_on` are shop-local calendar dates, both inclusive
 * (read back as midnight in the app timezone: use them as dates only, e.g. ->toDateString()).
 *
 * @property int $id
 * @property int $shop_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string|null $reason
 * @property ClosureSource $source
 */
#[Fillable(['starts_on', 'ends_on', 'reason', 'source'])]
class Closure extends Model
{
    use BelongsToShop;

    /** @use HasFactory<ClosureFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'source' => 'manual',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'source' => ClosureSource::class,
        ];
    }

    /**
     * Closures that touch the inclusive local date range [$from, $to] (both "Y-m-d").
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOverlapping(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from);
    }

    public function covers(string $date): bool
    {
        return $this->starts_on->toDateString() <= $date && $this->ends_on->toDateString() >= $date;
    }
}
