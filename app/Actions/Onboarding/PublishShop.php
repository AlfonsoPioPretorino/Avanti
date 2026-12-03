<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Domain\Onboarding\OnboardingChecklist;
use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Makes a shop visible to customers (active + published). Owner only; refused for suspended shops
 * and while required onboarding items are missing (errors under the `publish` key, in Italian).
 */
final class PublishShop
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user, Shop $shop): Shop
    {
        Gate::forUser($user)->authorize('update', $shop);

        return DB::transaction(function () use ($shop): Shop {
            // Re-read under lock: an admin may have suspended the shop since the page was loaded.
            $locked = Shop::query()->whereKey($shop->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isSuspended()) {
                throw ValidationException::withMessages(['publish' => __('onboarding.publish.suspended')]);
            }

            $missing = OnboardingChecklist::for($locked)->missing();

            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'publish' => array_map(
                        fn (string $item): string => __('onboarding.publish.missing.'.$item),
                        $missing,
                    ),
                ]);
            }

            $shop->forceFill(['status' => ShopStatus::Active, 'is_published' => true])->save();

            return $shop;
        });
    }
}
