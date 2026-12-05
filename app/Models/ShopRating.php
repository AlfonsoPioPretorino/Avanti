<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ratings\AuthorName;
use App\Domain\Tenancy\BelongsToShop;
use App\Enums\RatingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ShopRatingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A verified customer's rating of a shop (docs/09-RATINGS.md): 1–5 stars, optional plain text, one per
 * user per shop. Public id: `ulid`. The author's name is derived at render time (AuthorName), never stored.
 *
 * Nothing is mass-assignable: ratings change only through App\Actions\Rating\* (eligibility, shop row
 * lock, aggregate recalculation). For health categories the text and the reply are never shown, whatever
 * the columns hold (see publicBody() / publicReply()).
 *
 * @property int $id
 * @property string $ulid
 * @property int $shop_id
 * @property int $user_id
 * @property int|null $customer_id
 * @property int|null $appointment_id
 * @property CarbonImmutable $visited_at
 * @property int $stars
 * @property string|null $body
 * @property CarbonImmutable|null $edited_at
 * @property RatingStatus $status
 * @property string|null $hidden_reason
 * @property int|null $hidden_by_user_id
 * @property CarbonImmutable|null $hidden_at
 * @property string|null $reply_body
 * @property int|null $reply_by_user_id
 * @property CarbonImmutable|null $replied_at
 * @property CarbonImmutable|null $reply_edited_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ShopRating extends Model
{
    use BelongsToShop;

    /** @use HasFactory<ShopRatingFactory> */
    use HasFactory, HasUlids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'published',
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
            'visited_at' => 'immutable_datetime',
            'edited_at' => 'immutable_datetime',
            'hidden_at' => 'immutable_datetime',
            'replied_at' => 'immutable_datetime',
            'reply_edited_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'stars' => 'integer',
            'status' => RatingStatus::class,
        ];
    }

    /**
     * The rated shop, soft-deleted ones included (the rating outlives a deleted shop: admin, "Le mie valutazioni").
     * Overrides BelongsToShop::shop().
     *
     * @return BelongsTo<Shop, $this>
     */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by_user_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function replyBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reply_by_user_id')->withTrashed();
    }

    /**
     * @return HasMany<RatingReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(RatingReport::class);
    }

    /**
     * @return HasMany<RatingReport, $this>
     */
    public function openReports(): HasMany
    {
        return $this->reports()->whereNull('resolved_at');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), RatingStatus::Published->value);
    }

    public function isPublished(): bool
    {
        return $this->status === RatingStatus::Published;
    }

    public function isHidden(): bool
    {
        return $this->status === RatingStatus::Hidden;
    }

    /** "Giulia B.", or "Paziente verificato" in a health category. Needs the `user` relation. */
    public function authorName(bool $health): string
    {
        return AuthorName::for($this->user, $health);
    }

    /** The text as the public (and the owner) may see it: never for health categories. */
    public function publicBody(bool $health): ?string
    {
        return $health || blank($this->body) ? null : $this->body;
    }

    /** The owner's reply as it may be shown: never for health categories. */
    public function publicReply(bool $health): ?string
    {
        return $health || blank($this->reply_body) ? null : $this->reply_body;
    }

    public function hasReply(): bool
    {
        return filled($this->reply_body);
    }
}
