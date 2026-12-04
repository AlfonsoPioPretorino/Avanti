<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use Database\Factories\SaleItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A sale line with a snapshot of the product (name, SKU, unit price incl. VAT, VAT rate) at sale time.
 * `returned_quantity` grows with returns (App\Actions\Inventory\ReturnSaleItem), never above `quantity`.
 *
 * @property int $id
 * @property int $shop_id
 * @property int $sale_id
 * @property int $product_id
 * @property string $product_name
 * @property string|null $sku
 * @property int $unit_price_cents
 * @property string $vat_rate
 * @property int $quantity
 * @property int $returned_quantity
 * @property int $line_total_cents
 */
class SaleItem extends Model
{
    use BelongsToShop;

    /** @use HasFactory<SaleItemFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'returned_quantity' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price_cents' => 'integer',
            'vat_rate' => 'decimal:2',
            'quantity' => 'integer',
            'returned_quantity' => 'integer',
            'line_total_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function returnableQuantity(): int
    {
        return max(0, $this->quantity - $this->returned_quantity);
    }
}
