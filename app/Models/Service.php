<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A bookable service. Money in integer cents, VAT included; `price_cents` null means
 * "prezzo su richiesta". Soft-deleted so appointments keep their reference.
 *
 * Writes go through App\Actions\Service\* (validation, staff assignment within the same shop).
 *
 * @property int $id
 * @property int $shop_id
 * @property int|null $service_category_id
 * @property string $name
 * @property string|null $description
 * @property int $duration_minutes
 * @property int $buffer_before_minutes
 * @property int $buffer_after_minutes
 * @property int|null $price_cents
 * @property string $vat_rate
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable([
    'service_category_id', 'name', 'description', 'duration_minutes', 'buffer_before_minutes',
    'buffer_after_minutes', 'price_cents', 'vat_rate', 'is_active', 'sort_order',
])]
class Service extends Model
{
    use BelongsToShop;

    /** @use HasFactory<ServiceFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'buffer_before_minutes' => 0,
        'buffer_after_minutes' => 0,
        'vat_rate' => '22.00',
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'buffer_before_minutes' => 'integer',
            'buffer_after_minutes' => 'integer',
            'price_cents' => 'integer',
            'vat_rate' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ServiceCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /**
     * Staff members who perform this service. The pivot carries `shop_id` (filled and checked by
     * the StaffService pivot model): always attach through App\Actions\Service\* or pass shop_id.
     *
     * @return BelongsToMany<ShopMember, $this, StaffService>
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(ShopMember::class, 'staff_service')
            ->using(StaffService::class)
            ->withPivot('shop_id')
            ->withTimestamps();
    }

    public function hasPriceOnRequest(): bool
    {
        return $this->price_cents === null;
    }
}
