<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Geo\ShopLocation;
use App\Domain\Shop\BookingSettings;
use App\Domain\Tenancy\ShopScope;
use App\Enums\LocationSource;
use App\Enums\ShopRole;
use App\Enums\ShopStatus;
use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The tenant. Internal bigint `id` for FKs; public `ulid` for URLs/APIs; `slug` for
 * `/s/{slug}` and `/gestione/{shop:slug}`.
 *
 * `status`, `plan_code`, `is_published` and `location_source` are deliberately NOT fillable: they change only through
 * dedicated actions (publish, suspend, plan change), never from request input.
 *
 * @property int $id
 * @property string $ulid
 * @property int $category_id
 * @property string $name
 * @property string $slug
 * @property ShopStatus $status
 * @property bool $is_published
 * @property string $timezone
 * @property array<string, string|null>|null $social_links
 * @property BookingSettings $booking_settings
 * @property string $plan_code
 * @property LocationSource|null $location_source
 * @property int $rating_count Published ratings (ShopRatingAggregate)
 * @property string|null $rating_avg Average of the published ratings, 2 decimals
 */
#[Fillable([
    'category_id', 'name', 'slug', 'description',
    'address_line', 'postal_code', 'city', 'province', 'country', 'latitude', 'longitude',
    'phone', 'email', 'website', 'social_links', 'logo_path', 'cover_path', 'accent_color', 'timezone',
    'legal_name', 'vat_number', 'tax_code', 'pec', 'sdi_code', 'booking_settings',
])]
class Shop extends Model
{
    /** @use HasFactory<ShopFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'is_published' => false,
        'country' => 'IT',
        'timezone' => 'Europe/Rome',
        'plan_code' => 'free',
        'booking_settings' => '{}',
        'rating_count' => 0,
    ];

    protected static function booted(): void
    {
        // Map pin follows the address: see App\Domain\Geo\ShopLocation.
        static::saving(ShopLocation::saving(...));
        static::saved(ShopLocation::saved(...));
    }

    /**
     * Only the public `ulid` column is generated; the primary key stays an auto-increment bigint.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ShopStatus::class,
            'is_published' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_source' => LocationSource::class,
            'social_links' => 'array',
            'booking_settings' => BookingSettings::class,
            'rating_count' => 'integer',
            'rating_avg' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Explicitly scoped by this shop's id, so the ShopScope is not needed (and is removed to keep
     * `$otherShop->members` meaningful outside of the current tenant, e.g. in the admin panel).
     *
     * @return HasMany<ShopMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ShopMember::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * @return HasMany<ShopMember, $this>
     */
    public function owners(): HasMany
    {
        return $this->members()->where('role', ShopRole::Owner->value)->where('is_active', true);
    }

    /**
     * Weekly opening ranges (local TIME). Explicitly scoped by this shop, like members().
     *
     * @return HasMany<OpeningHour, $this>
     */
    public function openingHours(): HasMany
    {
        return $this->hasMany(OpeningHour::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * Whole-day closures (shop-local dates, inclusive). Explicitly scoped by this shop.
     *
     * @return HasMany<Closure, $this>
     */
    public function closures(): HasMany
    {
        return $this->hasMany(Closure::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * Gallery photos in display order. Explicitly scoped by this shop's id (ShopScope removed, as for members()).
     *
     * @return HasMany<ShopPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ShopPhoto::class)->withoutGlobalScope(ShopScope::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Explicitly scoped by this shop's id (ShopScope removed, like members()). Also used for scoped
     * route bindings of `{service}` under /gestione/{shop}.
     *
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * @return HasMany<ServiceCategory, $this>
     */
    public function serviceCategories(): HasMany
    {
        return $this->hasMany(ServiceCategory::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * Explicitly scoped by this shop's id (ShopScope removed, like members()). Also used for scoped
     * route bindings of `{customer}` (by ulid) under /gestione/{shop}.
     *
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * Inventory products, explicitly scoped by this shop's id. Also used for scoped route bindings of
     * `{product}` (by ulid) under /gestione/{shop}: soft-deleted products give 404.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * Product sales, explicitly scoped by this shop's id (scoped route binding of `{sale}` by ulid).
     *
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * Ratings of this shop (all statuses), explicitly scoped by this shop's id.
     *
     * @return HasMany<ShopRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(ShopRating::class)->withoutGlobalScope(ShopScope::class);
    }

    public function isActive(): bool
    {
        return $this->status === ShopStatus::Active;
    }

    public function isSuspended(): bool
    {
        return $this->status === ShopStatus::Suspended;
    }

    /**
     * Shops visible in public search and on `/s/{slug}`.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_published', true)->where('status', ShopStatus::Active->value);
    }
}
