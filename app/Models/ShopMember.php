<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\ImageProcessor;
use App\Domain\Tenancy\BelongsToShop;
use App\Domain\Tenancy\ShopScope;
use App\Enums\ShopRole;
use App\Enums\StaffPermission;
use Database\Factories\ShopMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A person working in a shop (owner or staff). `user_id` is null for staff without a login,
 * who only appear in the calendar.
 *
 * `shop_id`, `user_id`, `role` and invitation fields are NOT fillable: they are set by dedicated
 * actions (create shop, invite, accept invitation, change role) after authorisation.
 *
 * @property int $id
 * @property int $shop_id
 * @property int|null $user_id
 * @property string $display_name
 * @property ShopRole $role
 * @property Collection<int, StaffPermission>|null $permissions
 * @property string $calendar_color
 * @property bool $is_bookable
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable(['display_name', 'permissions', 'photo_path', 'calendar_color', 'is_bookable', 'is_active', 'sort_order'])]
#[Hidden(['invitation_token'])]
class ShopMember extends Model
{
    use BelongsToShop;

    /** @use HasFactory<ShopMemberFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ShopRole::class,
            'permissions' => AsEnumCollection::of(StaffPermission::class),
            'is_bookable' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'invitation_accepted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Weekly working ranges (local TIME). No rows = inherits the shop opening hours.
     *
     * @return HasMany<WorkingHour, $this>
     */
    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * @return HasMany<TimeOff, $this>
     */
    public function timeOffs(): HasMany
    {
        return $this->hasMany(TimeOff::class)->withoutGlobalScope(ShopScope::class);
    }

    /**
     * Services this member performs (pivot carries shop_id, see StaffService).
     *
     * @return BelongsToMany<Service, $this, StaffService>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'staff_service')
            ->using(StaffService::class)
            ->withPivot('shop_id')
            ->withTimestamps();
    }

    /**
     * Photo shown for this member: the one set by the owner (`photo_path`) wins, else the linked user's
     * own profile picture. Eager load `user:id,avatar_path` when listing members (no N+1).
     */
    public function photoPath(): ?string
    {
        $own = $this->getAttribute('photo_path');

        if (is_string($own) && $own !== '') {
            return $own;
        }

        if ($this->user_id === null) {
            return null;
        }

        $avatar = $this->user?->avatar_path;

        return is_string($avatar) && $avatar !== '' ? $avatar : null;
    }

    public function photoUrl(): ?string
    {
        return app(ImageProcessor::class)->url($this->photoPath());
    }

    public function isOwner(): bool
    {
        return $this->role === ShopRole::Owner;
    }

    /**
     * Owners implicitly hold every permission; staff only the ones toggled by the owner.
     */
    public function hasPermission(StaffPermission $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isOwner()) {
            return true;
        }

        return $this->permissions?->contains($permission) ?? false;
    }

    /**
     * True when this is the only active owner of its shop (it must never be removed or demoted).
     */
    public function isLastOwner(): bool
    {
        if (! $this->isOwner() || ! $this->is_active) {
            return false;
        }

        return ! static::query()
            ->withoutGlobalScope(ShopScope::class)
            ->where('shop_id', $this->shop_id)
            ->where('role', ShopRole::Owner->value)
            ->where('is_active', true)
            ->whereKeyNot($this->getKey())
            ->exists();
    }
}
