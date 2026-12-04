<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use App\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A recorded product sale (no payment processing). Optional customer and appointment of the same shop;
 * `shop_member_id` is the seller. `total_cents` is the sum of the lines at sale time (VAT included);
 * returns are tracked per line (`sale_items.returned_quantity`) and never change the total.
 *
 * Nothing is mass-assignable: sales are created only by App\Actions\Inventory\RecordSale.
 *
 * @property int $id
 * @property string $ulid
 * @property int $shop_id
 * @property int|null $customer_id
 * @property int|null $appointment_id
 * @property int|null $shop_member_id
 * @property int|null $created_by_user_id
 * @property PaymentMethod|null $payment_method
 * @property int $total_cents
 * @property string|null $note
 * @property CarbonImmutable $sold_at
 */
class Sale extends Model
{
    use BelongsToShop;

    /** @use HasFactory<SaleFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $guarded = ['*'];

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
            'payment_method' => PaymentMethod::class,
            'total_cents' => 'integer',
            'sold_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<ShopMember, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(ShopMember::class, 'shop_member_id');
    }

    /**
     * Sales a member may see: owners every sale, staff only their own.
     *
     * @param  Builder<Sale>  $query
     * @return Builder<Sale>
     */
    public function scopeVisibleTo(Builder $query, ShopMember $membership): Builder
    {
        if ($membership->isOwner()) {
            return $query;
        }

        return $query->where('shop_member_id', $membership->exists ? $membership->getKey() : 0);
    }
}
