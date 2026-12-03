<?php

declare(strict_types=1);

namespace App\Models;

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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * `is_super_admin` and `blocked_at` are deliberately NOT fillable: set them explicitly
 * (forceFill / Filament action), never from request input.
 */
#[Fillable(['first_name', 'last_name', 'email', 'phone', 'password', 'locale', 'notify_reminders'])]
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
