<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\ShopRole;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Adds a calendar-only resource (e.g. a part-timer or a chair): no user, no e-mail, no permissions.
 */
final class CreateStaffWithoutLogin
{
    /**
     * @param  array<string, mixed>  $input  keys: display_name
     *
     * @throws ValidationException
     */
    public function handle(Shop $shop, array $input): ShopMember
    {
        $validated = Validator::make($input, [
            'display_name' => ['required', 'string', 'max:100'],
        ], [], [
            'display_name' => __('staff.fields.display_name'),
        ])->validate();

        $member = new ShopMember([
            'display_name' => trim((string) $validated['display_name']),
            'permissions' => [],
            'calendar_color' => StaffDefaults::nextCalendarColor($shop),
            'is_bookable' => true,
            'is_active' => true,
            'sort_order' => StaffDefaults::nextSortOrder($shop),
        ]);
        $member->forceFill([
            'shop_id' => $shop->id,
            'user_id' => null,
            'role' => ShopRole::Staff,
        ])->save();

        return $member;
    }
}
