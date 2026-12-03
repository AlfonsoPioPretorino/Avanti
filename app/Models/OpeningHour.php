<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use Database\Factories\OpeningHourFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One opening range of a shop on an ISO weekday, as local wall-clock TIME in the shop timezone.
 * Written only by App\Actions\Hours\SaveOpeningHours (the whole week is replaced at once).
 *
 * @property int $id
 * @property int $shop_id
 * @property int $day_of_week 1 = Monday … 7 = Sunday
 * @property string $opens_at "HH:MM:SS"
 * @property string $closes_at "HH:MM:SS"
 */
#[Fillable(['day_of_week', 'opens_at', 'closes_at'])]
class OpeningHour extends Model
{
    use BelongsToShop;

    /** @use HasFactory<OpeningHourFactory> */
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
}
