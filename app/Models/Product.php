<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A product sold by the shop (inventory). Money in integer cents; `price_cents` includes VAT,
 * `cost_cents` is the purchase cost (owner only). Public id: `ulid` (route key).
 *
 * `stock_quantity` is NOT fillable: it changes only through App\Domain\Inventory\StockLedger, which
 * appends a stock_movements row under the product row lock, so the stock always equals the ledger.
 *
 * @property int $id
 * @property string $ulid
 * @property int $shop_id
 * @property string $name
 * @property string|null $category
 * @property string|null $sku
 * @property string|null $barcode
 * @property int|null $cost_cents
 * @property int $price_cents
 * @property string $vat_rate
 * @property int $stock_quantity
 * @property int|null $low_stock_threshold
 * @property bool $is_active
 */
#[Fillable([
    'name', 'category', 'sku', 'barcode', 'cost_cents', 'price_cents', 'vat_rate', 'low_stock_threshold', 'is_active',
])]
class Product extends Model
{
    use BelongsToShop;

    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'vat_rate' => '22.00',
        'stock_quantity' => 0,
        'is_active' => true,
    ];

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
            'cost_cents' => 'integer',
            'price_cents' => 'integer',
            'vat_rate' => 'decimal:2',
            'stock_quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Active products at or below their own threshold (products without a threshold never alert).
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereNotNull('low_stock_threshold')
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold');
    }

    public function isLowStock(): bool
    {
        return $this->is_active
            && $this->low_stock_threshold !== null
            && $this->stock_quantity <= $this->low_stock_threshold;
    }
}
