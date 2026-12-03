<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Domain\Tenancy\ShopScope;
use App\Enums\ShopRole;
use App\Enums\StaffPermission;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Updates a member's profile, role, permissions, flags and the services they perform.
 *
 * Rules: the last active owner can be neither demoted nor deactivated; only members with a login
 * can be owners; a pending invitation cannot be activated by hand (it activates on acceptance).
 * Service ids are checked against the member's shop.
 */
final class UpdateStaffMember
{
    /**
     * @param  array<string, mixed>  $input  keys: display_name, role, permissions, calendar_color,
     *                                       is_bookable, is_active, sort_order, services
     *
     * @throws ValidationException
     */
    public function handle(ShopMember $member, array $input): ShopMember
    {
        /** @var Shop $shop */
        $shop = $member->shop()->firstOrFail();

        $input['services'] = array_values((array) ($input['services'] ?? []));
        $input['permissions'] = array_values((array) ($input['permissions'] ?? []));

        $validated = Validator::make($input, [
            'display_name' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::enum(ShopRole::class)],
            'permissions' => ['array'],
            'permissions.*' => [Rule::enum(StaffPermission::class)],
            'calendar_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_bookable' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'services' => ['array'],
            'services.*' => [
                'integer', 'distinct',
                Rule::exists('services', 'id')->where('shop_id', $shop->id)->whereNull('deleted_at'),
            ],
        ], [
            'services.*.exists' => __('staff.validation.services_invalid'),
        ], [
            'display_name' => __('staff.fields.display_name'),
            'role' => __('staff.fields.role'),
            'permissions' => __('staff.fields.permissions'),
            'permissions.*' => __('staff.fields.permissions'),
            'calendar_color' => __('staff.fields.calendar_color'),
            'is_bookable' => __('staff.fields.is_bookable'),
            'is_active' => __('staff.fields.is_active'),
            'sort_order' => __('staff.fields.sort_order'),
            'services' => __('staff.fields.services'),
            'services.*' => __('staff.fields.services'),
        ])->validate();

        $role = ShopRole::from((string) $validated['role']);
        $isActive = (bool) ($validated['is_active'] ?? $member->is_active);

        if ($role === ShopRole::Owner && $member->user_id === null) {
            throw ValidationException::withMessages(['role' => __('staff.validation.owner_requires_login')]);
        }

        if ($isActive && ! $member->is_active && $member->user_id === null && ResendStaffInvitation::isPending($member)) {
            throw ValidationException::withMessages(['is_active' => __('staff.validation.pending_cannot_activate')]);
        }

        return DB::transaction(function () use ($member, $shop, $validated, $role, $isActive): ShopMember {
            // Serialise owner changes of this shop so two concurrent demotions can't both pass.
            ShopMember::query()->withoutGlobalScope(ShopScope::class)
                ->where('shop_id', $shop->id)->where('role', ShopRole::Owner->value)
                ->lockForUpdate()->get();

            $member->refresh();

            if ($member->isLastOwner() && ($role !== ShopRole::Owner || ! $isActive)) {
                throw ValidationException::withMessages([
                    $role !== ShopRole::Owner ? 'role' : 'is_active' => __('staff.validation.last_owner'),
                ]);
            }

            $member->fill([
                'display_name' => trim((string) $validated['display_name']),
                'permissions' => array_values(array_unique($validated['permissions'] ?? [])),
                'calendar_color' => strtoupper((string) $validated['calendar_color']),
                'is_bookable' => (bool) ($validated['is_bookable'] ?? $member->is_bookable),
                'is_active' => $isActive,
                'sort_order' => (int) ($validated['sort_order'] ?? $member->sort_order),
            ]);
            $member->forceFill(['role' => $role])->save();

            $pivot = [];
            foreach ((array) ($validated['services'] ?? []) as $id) {
                $pivot[(int) $id] = ['shop_id' => $shop->id];
            }
            $member->services()->sync($pivot);

            return $member;
        });
    }
}
