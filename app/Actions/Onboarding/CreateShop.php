<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Actions\Staff\StaffDefaults;
use App\Domain\Onboarding\ShopSlug;
use App\Domain\Shop\BookingSettings;
use App\Enums\ShopRole;
use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Creates a draft shop and makes its creator the owner (who is also staff #1, bookable by default).
 * The shop stays unpublished until PublishShop.
 */
final class CreateShop
{
    /** New shops per user per day (anti-abuse: each shop is a tenant with its own data). */
    public const int MAX_PER_DAY = 5;

    /**
     * @param  array<string, mixed>  $input  keys: name, category_id, description
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): Shop
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'name' => __('settings.fields.name'),
            'category_id' => __('settings.fields.category_id'),
            'description' => __('settings.fields.description'),
        ])->validate();

        $limiterKey = self::throttleKey($user);

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_PER_DAY)) {
            throw ValidationException::withMessages(['name' => __('onboarding.create.throttled')]);
        }

        $name = trim((string) $validated['name']);
        $description = trim((string) ($validated['description'] ?? ''));

        // The slug check and insert can race with another signup: retry with a fresh slug on a unique violation.
        for ($attempt = 1; ; $attempt++) {
            try {
                $shop = DB::transaction(fn (): Shop => $this->create($user, $name, (int) $validated['category_id'], $description));
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }

        RateLimiter::hit($limiterKey, 86400);

        return $shop;
    }

    public static function throttleKey(User $user): string
    {
        return 'shop-create:'.$user->id;
    }

    private function create(User $user, string $name, int $categoryId, string $description): Shop
    {
        $shop = new Shop([
            'name' => $name,
            'slug' => ShopSlug::generate($name),
            'category_id' => $categoryId,
            'description' => $description === '' ? null : $description,
            'timezone' => 'Europe/Rome',
            'booking_settings' => BookingSettings::defaults(),
        ]);
        $shop->forceFill([
            'status' => ShopStatus::Draft,
            'is_published' => false,
        ])->save();

        $owner = new ShopMember([
            'display_name' => mb_substr(trim($user->full_name), 0, 100),
            'permissions' => [],
            'calendar_color' => StaffDefaults::nextCalendarColor($shop),
            'is_bookable' => true,
            'is_active' => true,
            'sort_order' => StaffDefaults::nextSortOrder($shop),
        ]);
        $owner->forceFill([
            'shop_id' => $shop->id,
            'user_id' => $user->id,
            'role' => ShopRole::Owner,
            'invitation_accepted_at' => now(),
        ])->save();

        return $shop;
    }
}
