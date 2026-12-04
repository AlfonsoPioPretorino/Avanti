<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use App\Enums\StockMovementType;
use Carbon\CarbonImmutable;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One row of the append-only stock ledger. `quantity` is the signed delta, `stock_after` the product's
 * stock right after it. Written only by App\Domain\Inventory\StockLedger; rows are never updated or
 * deleted (a mistake is corrected with a new adjustment).
 *
 * @property int $id
 * @property int $shop_id
 * @property int $product_id
 * @property StockMovementType $type
 * @property int $quantity
 * @property int $stock_after
 * @property int|null $unit_cost_cents
 * @property int|null $sale_item_id
 * @property string|null $note
 * @property int|null $created_by_user_id
 * @property CarbonImmutable $created_at
 */
class StockMovement extends Model
{
    use BelongsToShop;

    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock movements are append-only.'));
        static::deleting(fn () => throw new LogicException('Stock movements are append-only.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'integer',
            'stock_after' => 'integer',
            'unit_cost_cents' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<SaleItem, $this>
     */
    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id')->withTrashed();
    }
}
