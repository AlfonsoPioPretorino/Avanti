<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\ImageProcessor;
use App\Domain\Tenancy\HasShopMemberships;
use App\Enums\ConsentType;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * `is_super_admin`, `blocked_at` and `avatar_path` are deliberately NOT fillable: set them explicitly
 * (forceFill / Filament action / UpdateAvatar), never from request input.
 */
#[Fillable(['first_name', 'last_name', 'email', 'phone', 'password', 'locale', 'notify_reminders', 'notify_rating_invitations'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    use HasShopMemberships;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'notify_reminders' => 'boolean',
            'notify_rating_invitations' => 'boolean',
            'blocked_at' => 'datetime',
        ];
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /** Public URL of the profile picture (UpdateAvatar), null when the user has none. */
    public function avatarUrl(): ?string
    {
        return app(ImageProcessor::class)->url($this->avatar_path);
    }

    /** "MR" for Marco Rossi: fallback shown when there is no profile picture. */
    public function initials(): string
    {
        return mb_strtoupper(mb_substr((string) $this->first_name, 0, 1).mb_substr((string) $this->last_name, 0, 1));
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * @return HasMany<Consent, $this>
     */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /**
     * Favourite shops, most recently added first. Includes shops that are no longer public: filter
     * with Shop::publiclyVisible() where only bookable shops should show.
     *
     * @return BelongsToMany<Shop, $this>
     */
    public function favouriteShops(): BelongsToMany
    {
        return $this->belongsToMany(Shop::class, 'favourites')
            ->withPivot('created_at')
            ->orderByPivot('created_at', 'desc')
            ->orderByPivot('id', 'desc');
    }

    /**
     * Per-shop customer profiles linked to this account (one per shop booked with).
     *
     * @return HasMany<Customer, $this>
     */
    public function customerProfiles(): HasMany
    {
        return $this->hasMany(Customer::class)->withoutGlobalScopes();
    }

    /**
     * The user's shop ratings (all shops, any status).
     *
     * @return HasMany<ShopRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(ShopRating::class)->withoutGlobalScopes();
    }

    public function hasFavourite(Shop|int $shop): bool
    {
        $shopId = $shop instanceof Shop ? $shop->getKey() : $shop;

        return $this->favouriteShops()->whereKey($shopId)->exists();
    }

    /** Consents are append-only: the latest row for the type wins. */
    public function hasGrantedConsent(ConsentType $type): bool
    {
        $latest = $this->consents()
            ->where('type', $type)
            ->latest('created_at')
            ->latest('id')
            ->first();

        return $latest !== null && $latest->granted;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_super_admin && ! $this->isBlocked();
    }

    public function getFilamentName(): string
    {
        return $this->full_name;
    }
}
